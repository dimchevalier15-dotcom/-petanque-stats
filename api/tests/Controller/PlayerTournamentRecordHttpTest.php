<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Player;
use App\Entity\User;
use App\Enum\UserRole;
use App\Tests\Support\WebDatabaseTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Plays whole tournaments through the API, the first registered team winning every match it plays,
 * then reads each player's record.
 */
final class PlayerTournamentRecordHttpTest extends WebDatabaseTestCase
{
    private KernelBrowser $client;

    private string $token = '';

    private int $userId = 0;

    public function testGuestsCannotReadARecord(): void
    {
        $client = $this->createDatabaseClient();
        $client->request('GET', '/api/players/1/tournament-record');

        self::assertSame(401, $client->getResponse()->getStatusCode());
    }

    public function testUnknownPlayerIsNotFound(): void
    {
        $this->signIn();

        $this->call('GET', '/api/players/999999999/tournament-record');

        self::assertSame(404, $this->client->getResponse()->getStatusCode());
    }

    /**
     * @param list<array{system: string, settings: array<string, int|string|bool>}> $stages
     * @param array<string, int> $expectedLevels
     */
    #[DataProvider('formats')]
    public function testEveryPlayerGetsTheResultOfTheWholeTournament(int $teamCount, array $stages, array $expectedLevels): void
    {
        $this->signIn();
        $players = $this->players($teamCount);
        $tournamentId = $this->play($stages, $players);

        $levels = [];
        $places = [];
        foreach ($players as $player) {
            $entry = $this->entry($player, $tournamentId);
            self::assertTrue($entry['countsInStats']);
            if (count($stages) === 1) {
                self::assertSame($teamCount, $entry['teamCount']);
            }
            self::assertNotEmpty($entry['matches']);
            $levels[$entry['result']['level']] = ($levels[$entry['result']['level']] ?? 0) + 1;
            $places[] = $entry['result']['place'];
        }
        ksort($levels);
        ksort($expectedLevels);
        self::assertSame($expectedLevels, $levels);
        self::assertSame('winner', $this->entry($players[0], $tournamentId)['result']['level']);
        self::assertSame(1, min($places));
    }

    public function testSwissKnockoutOutOfCountUsesTheQualifyingField(): void
    {
        $this->signIn();
        $players = $this->players(8);
        $tournamentId = $this->play([
            ['system' => 'swiss', 'settings' => ['rounds' => 3, 'qualifiers' => 4]],
            ['system' => 'knockout', 'settings' => ['thirdPlaceMatch' => false]],
        ], $players);

        self::assertSame(4, $this->entry($players[0], $tournamentId)['teamCount']);
        self::assertSame(4, $this->entry($players[3], $tournamentId)['teamCount']);
        self::assertSame(8, $this->entry($players[4], $tournamentId)['teamCount']);
        self::assertSame(8, $this->entry($players[7], $tournamentId)['teamCount']);
    }

    /**
     * @return iterable<string, array{int, list<array{system: string, settings: array<string, int|string|bool>}>, array<string, int>}>
     */
    public static function formats(): iterable
    {
        yield 'swiss then knockout' => [
            8,
            [
                ['system' => 'swiss', 'settings' => ['rounds' => 3, 'qualifiers' => 4]],
                ['system' => 'knockout', 'settings' => ['thirdPlaceMatch' => false]],
            ],
            ['winner' => 1, 'runner_up' => 1, 'third' => 2, 'ranked' => 4],
        ];
        yield 'knockout of 16' => [
            16,
            [['system' => 'knockout', 'settings' => ['thirdPlaceMatch' => false]]],
            ['winner' => 1, 'runner_up' => 1, 'third' => 2, 'quarter' => 4, 'round_of_16' => 8],
        ];
        yield 'abcd' => [
            8,
            [['system' => 'abcd', 'settings' => []]],
            ['winner' => 1, 'runner_up' => 1, 'third' => 1, 'ranked' => 1, 'quarter' => 4],
        ];
    }

    public function testNoPlaceBeforeTheTournamentIsFinished(): void
    {
        $this->signIn();
        $players = $this->players(4);
        $tournamentId = $this->play([['system' => 'knockout', 'settings' => []]], $players, false);

        $entry = $this->entry($players[0], $tournamentId);

        self::assertNull($entry['result']);
        self::assertSame('in_progress', $entry['status']);
        self::assertCount(1, $entry['matches']);
        self::assertSame([13, 5], [$entry['matches'][0]['scoreFor'], $entry['matches'][0]['scoreAgainst']]);
        self::assertCount(1, $entry['matches'][0]['opponents']);
        self::assertNull($entry['matches'][0]['opponents'][0]['userId']);
    }

    public function testUnrecordedTournamentStaysOutOfTheStats(): void
    {
        $this->signIn();
        $players = $this->players(2);
        $id = $this->play([['system' => 'knockout', 'settings' => ['thirdPlaceMatch' => false]]], $players);
        self::assertSame('unofficial', $this->entry($players[0], $id)['registration']);
        self::assertTrue($this->entry($players[0], $id)['countsInStats']);

        $detail = $this->call('GET', '/api/tournaments/'.$id);
        $this->call('PUT', '/api/tournaments/'.$id, [
            'name' => $detail['name'],
            'description' => $detail['description'],
            'minPlayersPerTeam' => $detail['minPlayersPerTeam'],
            'maxPlayersPerTeam' => $detail['maxPlayersPerTeam'],
            'pointsForWin' => $detail['pointsForWin'],
            'pointsForDraw' => $detail['pointsForDraw'],
            'drawsAllowed' => $detail['drawsAllowed'],
            'numberOfLanes' => $detail['numberOfLanes'],
            'excludedLaneNumbers' => $detail['excludedLaneNumbers'],
            'startsAt' => $detail['startsAt'],
            'endsAt' => $detail['endsAt'],
            'rules' => $detail['rules'],
            'registration' => 'unrecorded',
        ]);
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());

        $entry = $this->entry($players[0], $id);
        self::assertSame('unrecorded', $entry['registration']);
        self::assertFalse($entry['countsInStats']);
        self::assertSame('winner', $entry['result']['level']);
    }

    public function testOnlyMembersGetALinkToTheTournament(): void
    {
        $this->signIn();
        $players = $this->players(2);
        $id = $this->play([['system' => 'knockout', 'settings' => ['thirdPlaceMatch' => false]]], $players);
        self::assertTrue($this->entry($players[0], $id)['viewerCanOpen']);

        $stranger = new User('record-stranger-'.bin2hex(random_bytes(4)).'@test.local');
        $stranger->setPassword('unused');
        $this->em()->persist($stranger);
        $this->em()->flush();
        $this->token = static::getContainer()->get(JWTEncoderInterface::class)->encode([
            'username' => $stranger->getEmail(),
            'sub' => (string) $stranger->getId(),
        ]);

        self::assertFalse($this->entry($players[0], $id)['viewerCanOpen']);
    }

    public function testPlayerCanExcludeATournamentTheyDidNotPlay(): void
    {
        $this->signIn();
        $players = $this->players(2);
        $id = $this->play([['system' => 'knockout', 'settings' => ['thirdPlaceMatch' => false]]], $players);
        $before = $this->entry($players[0], $id);
        self::assertTrue($before['participationCounted']);
        self::assertTrue($before['countsInStats']);

        $detail = $this->call('GET', '/api/tournaments/'.$id);
        self::assertNull($detail['viewerParticipationCounted']);

        $playerUser = new User('record-player-'.bin2hex(random_bytes(4)).'@test.local');
        $playerUser->setPassword('unused');
        $player = $this->em()->find(Player::class, $players[0]);
        self::assertInstanceOf(Player::class, $player);
        $player->setUser($playerUser);
        $this->em()->persist($playerUser);
        $this->em()->flush();
        $adminToken = $this->token;
        $this->token = static::getContainer()->get(JWTEncoderInterface::class)->encode([
            'username' => $playerUser->getEmail(),
            'sub' => (string) $playerUser->getId(),
        ]);

        $updated = $this->call('PUT', '/api/tournaments/'.$id.'/participation', ['counted' => false]);
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        self::assertFalse($updated['viewerParticipationCounted']);

        $listed = $this->findListedTournament($id);
        self::assertFalse($listed['viewerIsAdmin']);
        self::assertFalse($listed['viewerParticipationCounted']);

        $this->token = $adminToken;
        $adminListed = $this->findListedTournament($id);
        self::assertTrue($adminListed['viewerIsAdmin']);
        $entry = $this->entry($players[0], $id);
        self::assertFalse($entry['participationCounted']);
        self::assertFalse($entry['countsInStats']);
        self::assertTrue($this->entry($players[1], $id)['participationCounted']);

        $this->token = static::getContainer()->get(JWTEncoderInterface::class)->encode([
            'username' => $playerUser->getEmail(),
            'sub' => (string) $playerUser->getId(),
        ]);
        $restored = $this->call('PUT', '/api/tournaments/'.$id.'/participation', ['counted' => true]);
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        self::assertTrue($restored['viewerParticipationCounted']);
        self::assertTrue($this->findListedTournament($id)['viewerParticipationCounted']);
        $this->token = $adminToken;
        self::assertTrue($this->entry($players[0], $id)['countsInStats']);
    }

    public function testPlayerCanExcludeASuperMelee(): void
    {
        $this->signIn();
        $players = $this->players(4);
        $id = (int) $this->call('POST', '/api/tournaments', [
            'name' => 'Super mêlée',
            'administratorUserIds' => [$this->userId],
            'minPlayersPerTeam' => 2,
            'maxPlayersPerTeam' => 2,
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
            'numberOfLanes' => 4,
            'excludedLaneNumbers' => [],
            'stages' => [['system' => 'super_melee', 'settings' => ['teamSize' => 2, 'rounds' => 3]]],
            'countryId' => $this->anyCountryId(),
        ])['id'];
        foreach ($players as $playerId) {
            $this->call('POST', '/api/tournaments/'.$id.'/melee-players', ['playerId' => $playerId]);
        }
        $detail = $this->call('POST', '/api/tournaments/'.$id.'/rounds', []);
        foreach ($detail['days'][0]['matches'] as $match) {
            $this->call('PATCH', '/api/tournaments/'.$id.'/matches/'.$match['id'].'/score', ['score1' => 13, 'score2' => 7]);
        }
        self::assertTrue($this->entry($players[0], $id)['participationCounted']);

        $playerUser = new User('record-melee-'.bin2hex(random_bytes(4)).'@test.local');
        $playerUser->setPassword('unused');
        $player = $this->em()->find(Player::class, $players[0]);
        self::assertInstanceOf(Player::class, $player);
        $player->setUser($playerUser);
        $this->em()->persist($playerUser);
        $this->em()->flush();
        $this->token = static::getContainer()->get(JWTEncoderInterface::class)->encode([
            'username' => $playerUser->getEmail(),
            'sub' => (string) $playerUser->getId(),
        ]);

        $updated = $this->call('PUT', '/api/tournaments/'.$id.'/participation', ['counted' => false]);
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        self::assertFalse($updated['viewerParticipationCounted']);
        self::assertFalse($this->entry($players[0], $id)['participationCounted']);
        self::assertTrue($this->entry($players[1], $id)['participationCounted']);
    }

    public function testSuperMeleeStaysInTheHistoryButOutOfTheStats(): void
    {
        $this->signIn();
        $players = $this->players(4);
        $id = (int) $this->call('POST', '/api/tournaments', [
            'name' => 'Super mêlée',
            'administratorUserIds' => [$this->userId],
            'minPlayersPerTeam' => 2,
            'maxPlayersPerTeam' => 2,
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
            'numberOfLanes' => 4,
            'excludedLaneNumbers' => [],
            'stages' => [['system' => 'super_melee', 'settings' => ['teamSize' => 2, 'rounds' => 3]]],
            'countryId' => $this->anyCountryId(),
        ])['id'];
        foreach ($players as $playerId) {
            $this->call('POST', '/api/tournaments/'.$id.'/melee-players', ['playerId' => $playerId]);
        }
        $detail = $this->call('POST', '/api/tournaments/'.$id.'/rounds', []);
        foreach ($detail['days'][0]['matches'] as $match) {
            $this->call('PATCH', '/api/tournaments/'.$id.'/matches/'.$match['id'].'/score', ['score1' => 13, 'score2' => 7]);
        }

        $entry = $this->entry($players[0], $id);

        self::assertFalse($entry['countsInStats']);
        self::assertTrue($entry['randomTeams']);
        self::assertCount(1, $entry['matches']);
        self::assertCount(1, $entry['matches'][0]['partners']);
        self::assertCount(2, $entry['matches'][0]['opponents']);
        self::assertContains($entry['matches'][0]['scoreFor'], [13, 7]);
    }

    private function signIn(): void
    {
        $this->client = $this->createDatabaseClient();
        $user = new User('record-'.bin2hex(random_bytes(4)).'@test.local');
        $user->setPassword('unused');
        $user->setRole(UserRole::MASTER);
        $this->em()->persist($user);
        $this->em()->flush();
        $this->userId = (int) $user->getId();
        $this->token = static::getContainer()->get(JWTEncoderInterface::class)->encode([
            'username' => $user->getEmail(),
            'sub' => (string) $user->getId(),
        ]);
    }

    /**
     * @return list<int>
     */
    private function players(int $count): array
    {
        $suffix = bin2hex(random_bytes(4));
        $players = [];
        for ($index = 1; $index <= $count; ++$index) {
            $player = new Player('Record', 'R'.$index, 'R'.$index.$suffix);
            $this->em()->persist($player);
            $players[] = $player;
        }
        $this->em()->flush();

        return array_map(static fn (Player $player): int => (int) $player->getId(), $players);
    }

    /**
     * @param list<array{system: string, settings: array<string, int|string|bool>}> $stages
     * @param list<int> $players one singles team each, strongest first
     */
    private function play(array $stages, array $players, bool $toTheEnd = true): int
    {
        $this->call('POST', '/api/tournaments', [
            'name' => 'Palmarès',
            'description' => null,
            'administratorUserIds' => [$this->userId],
            'minPlayersPerTeam' => 1,
            'maxPlayersPerTeam' => 1,
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
            'numberOfLanes' => 8,
            'excludedLaneNumbers' => [],
            'stages' => $stages,
            'countryId' => $this->anyCountryId(),
        ]);
        self::assertSame(201, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        $id = (int) $this->payload()['id'];
        $strength = [];
        foreach ($players as $index => $playerId) {
            $detail = $this->call('POST', '/api/tournaments/'.$id.'/teams', [
                'name' => 'Team '.$index,
                'playerIds' => [$playerId],
                'seeding' => 0,
            ]);
            self::assertSame(201, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
            foreach ($detail['teams'] as $team) {
                if ($team['players'][0]['id'] === $playerId) {
                    $strength[$team['id']] = $index;
                }
            }
        }
        for ($round = 0; $round < 30; ++$round) {
            $detail = $this->call('POST', '/api/tournaments/'.$id.'/rounds', []);
            if ($this->client->getResponse()->getStatusCode() !== 201) {
                break;
            }
            foreach ($detail['days'] as $day) {
                foreach ($day['matches'] as $match) {
                    if ($match['status'] === 'finished') {
                        continue;
                    }
                    $homeWins = $strength[$match['team1']['teamId']] < $strength[$match['team2']['teamId']];
                    $this->call('PATCH', '/api/tournaments/'.$id.'/matches/'.$match['id'].'/score', [
                        'score1' => $homeWins ? 13 : 5,
                        'score2' => $homeWins ? 5 : 13,
                    ]);
                    self::assertSame(200, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
                }
            }
            if (!$toTheEnd) {
                return $id;
            }
        }
        $this->call('POST', '/api/tournaments/'.$id.'/finish', []);
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());

        return $id;
    }

    /**
     * @return array<string, mixed>
     */
    private function findListedTournament(int $tournamentId): array
    {
        $list = $this->call('GET', '/api/tournaments');
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        foreach ($list as $row) {
            if ($row['id'] === $tournamentId) {
                return $row;
            }
        }
        self::fail('The tournament is missing from the list.');
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(int $playerId, int $tournamentId): array
    {
        $record = $this->call('GET', '/api/players/'.$playerId.'/tournament-record');
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        foreach ($record['tournaments'] as $entry) {
            if ($entry['tournamentId'] === $tournamentId) {
                return $entry;
            }
        }
        self::fail('The tournament is missing from the record.');
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     */
    private function call(string $method, string $uri, ?array $body = null): array
    {
        $this->client->request($method, $uri, server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->token,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], content: $body === null ? '' : json_encode((object) $body, JSON_THROW_ON_ERROR));

        return $this->payload();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $decoded = json_decode((string) $this->client->getResponse()->getContent(), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
