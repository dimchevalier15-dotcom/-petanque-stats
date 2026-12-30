<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Player;
use App\Entity\User;
use App\Enum\UserRole;
use App\Tests\Support\WebDatabaseTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class PlayerTournamentInteractionsHttpTest extends WebDatabaseTestCase
{
    private KernelBrowser $client;

    private string $token = '';

    private int $userId = 0;

    public function testGuestsCannotReadInteractions(): void
    {
        $client = $this->createDatabaseClient();
        $client->request('GET', '/api/players/1/tournament-record/players');

        self::assertSame(401, $client->getResponse()->getStatusCode());
    }

    public function testUnknownPlayerIsNotFound(): void
    {
        $this->signIn();
        $this->call('GET', '/api/players/999999999/tournament-record/players');

        self::assertSame(404, $this->client->getResponse()->getStatusCode());
    }

    public function testInvalidRegistrationIsRejected(): void
    {
        $this->signIn();
        $this->call('GET', '/api/players/1/tournament-record/players?registrations=nope');

        self::assertSame(422, $this->client->getResponse()->getStatusCode());
    }

    public function testNemesisAndVictimNeedTwoMeetings(): void
    {
        $this->signIn();
        $players = $this->players(2);
        $this->playSingles($players);
        $once = $this->interactions($players[0]);
        self::assertNull($once['nemesis']);
        self::assertNull($once['victim']);

        $this->playSingles($players);
        $twice = $this->interactions($players[0]);
        self::assertSame($players[1], $twice['victim']['player']['id']);
        self::assertSame(2, $twice['victim']['won']);
        self::assertSame(0, $twice['victim']['lost']);
        self::assertNull($twice['nemesis']);

        $loser = $this->interactions($players[1]);
        self::assertSame($players[0], $loser['nemesis']['player']['id']);
        self::assertSame(0, $loser['nemesis']['won']);
        self::assertSame(2, $loser['nemesis']['lost']);
    }

    public function testBestPartnersNeedThreeMatchesTogether(): void
    {
        $this->signIn();
        $players = $this->players(4);
        $this->playDoubles($players);
        $this->playDoubles($players);
        $early = $this->interactions($players[0]);
        self::assertNull($early['bestDoublette']);
        self::assertNull($early['bestWinRate']);

        $this->playDoubles($players);
        $ready = $this->interactions($players[0]);
        self::assertSame($players[1], $ready['bestDoublette']['player']['id']);
        self::assertSame(100, $ready['bestDoublette']['winRate']);
        self::assertSame($players[1], $ready['bestWinRate']['player']['id']);
        self::assertNull($ready['bestTriplette']);
        self::assertSame($players[1], $ready['frequentPartners'][0]['player']['id']);
        self::assertSame(3, $ready['frequentPartners'][0]['tournaments']);
    }

    public function testUnrecordedTournamentsStayOutUnlessAsked(): void
    {
        $this->signIn();
        $players = $this->players(2);
        $first = $this->playSingles($players);
        $second = $this->playSingles($players);
        $this->markUnrecorded($first);
        $this->markUnrecorded($second);

        $hidden = $this->interactions($players[0]);
        self::assertNull($hidden['victim']);

        $shown = $this->call('GET', '/api/players/'.$players[0].'/tournament-record/players?registrations=unrecorded');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame($players[1], $shown['victim']['player']['id']);
    }

    /**
     * @return array<string, mixed>
     */
    private function interactions(int $playerId): array
    {
        $payload = $this->call('GET', '/api/players/'.$playerId.'/tournament-record/players');
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());

        return $payload;
    }

    /**
     * @param list<int> $players strongest first
     */
    private function playSingles(array $players): int
    {
        return $this->play(1, $players);
    }

    /**
     * @param list<int> $players first two share a team and always win
     */
    private function playDoubles(array $players): int
    {
        return $this->play(2, $players);
    }

    /**
     * @param list<int> $players
     */
    private function play(int $teamSize, array $players): int
    {
        $this->call('POST', '/api/tournaments', [
            'name' => 'Interactions',
            'administratorUserIds' => [$this->userId],
            'minPlayersPerTeam' => $teamSize,
            'maxPlayersPerTeam' => $teamSize,
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
            'numberOfLanes' => 4,
            'excludedLaneNumbers' => [],
            'stages' => [['system' => 'knockout', 'settings' => ['thirdPlaceMatch' => false]]],
            'countryId' => $this->anyCountryId(),
        ]);
        self::assertSame(201, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        $id = (int) $this->payload()['id'];
        $chunks = array_chunk($players, $teamSize);
        $winningTeamId = 0;
        foreach ($chunks as $index => $chunk) {
            $detail = $this->call('POST', '/api/tournaments/'.$id.'/teams', [
                'name' => 'Team '.$index,
                'playerIds' => $chunk,
                'seeding' => 0,
            ]);
            self::assertSame(201, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
            if ($index === 0) {
                foreach ($detail['teams'] as $team) {
                    if ($team['name'] === 'Team 0') {
                        $winningTeamId = (int) $team['id'];
                    }
                }
            }
        }
        for ($round = 0; $round < 10; ++$round) {
            $detail = $this->call('POST', '/api/tournaments/'.$id.'/rounds', []);
            if ($this->client->getResponse()->getStatusCode() !== 201) {
                break;
            }
            foreach ($detail['days'] as $day) {
                foreach ($day['matches'] as $match) {
                    if ($match['status'] === 'finished') {
                        continue;
                    }
                    $homeWins = (int) $match['team1']['teamId'] === $winningTeamId;
                    $this->call('PATCH', '/api/tournaments/'.$id.'/matches/'.$match['id'].'/score', [
                        'score1' => $homeWins ? 13 : 4,
                        'score2' => $homeWins ? 4 : 13,
                    ]);
                }
            }
        }
        $this->call('POST', '/api/tournaments/'.$id.'/finish', []);
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());

        return $id;
    }

    private function markUnrecorded(int $tournamentId): void
    {
        $detail = $this->call('GET', '/api/tournaments/'.$tournamentId);
        $this->call('PUT', '/api/tournaments/'.$tournamentId, [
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
    }

    /**
     * @return list<int>
     */
    private function players(int $count): array
    {
        $suffix = bin2hex(random_bytes(4));
        $players = [];
        for ($index = 1; $index <= $count; ++$index) {
            $player = new Player('Interact', 'P'.$index, 'P'.$index.$suffix);
            $this->em()->persist($player);
            $players[] = $player;
        }
        $this->em()->flush();

        return array_map(static fn (Player $player): int => (int) $player->getId(), $players);
    }

    private function signIn(): void
    {
        $this->client = $this->createDatabaseClient();
        $user = new User('interact-'.bin2hex(random_bytes(4)).'@test.local');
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
        $decoded = json_decode((string) $this->client->getResponse()->getContent(), true);

        return is_array($decoded) ? $decoded : [];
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
