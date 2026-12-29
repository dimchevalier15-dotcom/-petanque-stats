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

/** A tournament match and the match tracked ball by ball. */
final class TournamentStatsLinkHttpTest extends WebDatabaseTestCase
{
    private KernelBrowser $client;

    private string $token = '';

    public function testTrackedMatchIsLinkedAndReportsItsScore(): void
    {
        [$tournamentId, $match] = $this->tournament();
        $base = '/api/tournaments/'.$tournamentId;

        $prefill = $this->call('GET', $base.'/matches/'.$match['id'].'/stats-prefill');
        $this->assertStatus(200);
        self::assertSame([0, 0], [$prefill['openingScoreA'], $prefill['openingScoreB']]);
        $this->call('PATCH', $base.'/matches/'.$match['id'].'/score', ['score1' => 7, 'score2' => 5, 'live' => true]);
        $this->assertStatus(200);
        $prefill = $this->call('GET', $base.'/matches/'.$match['id'].'/stats-prefill');
        self::assertSame([7, 5], [$prefill['openingScoreA'], $prefill['openingScoreB']]);
        $teamA = array_column($prefill['teamA']['players'], 'id');
        $teamB = array_column($prefill['teamB']['players'], 'id');
        self::assertCount(1, $teamA);

        $gameId = $this->createGame($teamA, $teamB, $match['id']);
        $links = $this->call('GET', $base.'/stats-links');
        self::assertSame([['matchId' => $match['id'], 'gameId' => $gameId, 'canUnlink' => true]], $links);
        $this->call('GET', $base.'/matches/'.$match['id'].'/stats-prefill');
        $this->assertStatus(409);

        $this->completeGame($gameId, $teamA, $teamB);

        $scored = $this->match($tournamentId, $match['id']);
        self::assertSame([13, 0, 'finished'], [$scored['score1'], $scored['score2'], $scored['status']]);
        $link = $this->call('GET', '/api/matches/'.$gameId.'/tournament-link')['link'];
        self::assertSame([$tournamentId, $match['id'], true], [$link['tournamentId'], $link['matchId'], $link['canOpen']]);

        $this->call('DELETE', $base.'/matches/'.$match['id'].'/stats-link');
        $this->assertStatus(204);
        self::assertSame([], $this->call('GET', $base.'/stats-links'));
        self::assertNull($this->call('GET', '/api/matches/'.$gameId.'/tournament-link')['link']);
        self::assertSame(13, $this->match($tournamentId, $match['id'])['score1']);
    }

    public function testAScoreAlreadyValidatedIsKept(): void
    {
        [$tournamentId, $match] = $this->tournament();
        $teamA = [$match['playerA']];
        $teamB = [$match['playerB']];
        $gameId = $this->createGame($teamA, $teamB, $match['id']);
        $this->call('PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$match['id'].'/score', ['score1' => 4, 'score2' => 13]);
        $this->assertStatus(200);

        $this->completeGame($gameId, $teamA, $teamB);

        self::assertSame(4, $this->match($tournamentId, $match['id'])['score1']);
    }

    public function testAMatchThatCannotBeLinkedIsStillSaved(): void
    {
        [$tournamentId, $match] = $this->tournament();
        $first = $this->createGame([$match['playerA']], [$match['playerB']], $match['id']);
        $second = $this->createGame([$match['playerA']], [$match['playerB']], $match['id']);

        self::assertNotSame($first, $second);
        self::assertSame([$first], array_column($this->call('GET', '/api/tournaments/'.$tournamentId.'/stats-links'), 'gameId'));
        self::assertNull($this->call('GET', '/api/matches/'.$second.'/tournament-link')['link']);
    }

    public function testOutsidersCannotReachOrLinkATournamentMatch(): void
    {
        [$tournamentId, $match] = $this->tournament();
        $stranger = new User('stats-stranger-'.bin2hex(random_bytes(4)).'@test.local');
        $stranger->setPassword('unused');
        $this->em()->persist($stranger);
        $this->em()->flush();
        $this->token = static::getContainer()->get(JWTEncoderInterface::class)->encode([
            'username' => $stranger->getEmail(),
            'sub' => (string) $stranger->getId(),
        ]);

        $this->call('GET', '/api/tournaments/'.$tournamentId.'/matches/'.$match['id'].'/stats-prefill');
        $this->assertStatus(404);
        $gameId = $this->createGame([$match['playerA']], [$match['playerB']], $match['id']);
        self::assertNull($this->call('GET', '/api/matches/'.$gameId.'/tournament-link')['link']);
    }

    /**
     * A generated singles knockout, run by an administrator who does not play.
     *
     * @return array{int, array{id: int, playerA: int, playerB: int}}
     */
    private function tournament(): array
    {
        $this->client = $this->createDatabaseClient();
        $admin = new User('stats-'.bin2hex(random_bytes(4)).'@test.local');
        $admin->setPassword('unused');
        $admin->setRole(UserRole::MASTER);
        $this->em()->persist($admin);
        $players = [];
        for ($index = 1; $index <= 2; ++$index) {
            $player = new Player('Stats', 'S'.$index, 'S'.$index.bin2hex(random_bytes(4)));
            $this->em()->persist($player);
            $players[] = $player;
        }
        $this->em()->flush();
        $this->token = static::getContainer()->get(JWTEncoderInterface::class)->encode([
            'username' => $admin->getEmail(),
            'sub' => (string) $admin->getId(),
        ]);
        $country = $this->em()->getRepository(\App\Entity\Country::class)->findOneBy([]);
        self::assertNotNull($country);

        $id = (int) $this->call('POST', '/api/tournaments', [
            'name' => 'Lien stats',
            'description' => null,
            'administratorUserIds' => [(int) $admin->getId()],
            'minPlayersPerTeam' => 1,
            'maxPlayersPerTeam' => 1,
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
            'numberOfLanes' => 2,
            'excludedLaneNumbers' => [],
            'stages' => [['system' => 'knockout', 'settings' => ['thirdPlaceMatch' => false]]],
            'countryId' => (int) $country->getId(),
        ])['id'];
        $this->assertStatus(201);
        foreach ($players as $index => $player) {
            $this->call('POST', '/api/tournaments/'.$id.'/teams', [
                'name' => 'Team '.$index,
                'playerIds' => [(int) $player->getId()],
                'seeding' => 0,
            ]);
            $this->assertStatus(201);
        }
        $detail = $this->call('POST', '/api/tournaments/'.$id.'/rounds', []);
        $this->assertStatus(201);
        $match = $detail['days'][0]['matches'][0];
        $playerOf = [];
        foreach ($detail['teams'] as $team) {
            $playerOf[$team['id']] = (int) $team['players'][0]['id'];
        }

        return [$id, [
            'id' => (int) $match['id'],
            'playerA' => $playerOf[$match['team1']['teamId']],
            'playerB' => $playerOf[$match['team2']['teamId']],
        ]];
    }

    /**
     * @param list<int> $teamA
     * @param list<int> $teamB
     */
    private function createGame(array $teamA, array $teamB, int $tournamentMatchId): int
    {
        $created = $this->call('POST', '/api/matches', [
            'type' => 'tete_a_tete',
            'targetScore' => 13,
            'statisticsMode' => 'standard',
            'teamA' => $teamA,
            'teamB' => $teamB,
            'tournamentMatchId' => $tournamentMatchId,
        ]);
        $this->assertStatus(201);

        return (int) $created['id'];
    }

    /**
     * @param list<int> $teamA
     * @param list<int> $teamB
     */
    private function completeGame(int $gameId, array $teamA, array $teamB): void
    {
        $ends = [];
        foreach ([3, 3, 3, 3, 1] as $index => $points) {
            $ends[] = ['index' => $index + 1, 'winner' => 'A', 'points' => $points, 'shots' => []];
        }
        $this->call('POST', '/api/matches/'.$gameId.'/complete', [
            'type' => 'tete_a_tete',
            'targetScore' => 13,
            'statisticsMode' => 'standard',
            'teamA' => $teamA,
            'teamB' => $teamB,
            'ends' => $ends,
        ]);
        $this->assertStatus(200);
    }

    /**
     * @return array<string, mixed>
     */
    private function match(int $tournamentId, int $matchId): array
    {
        foreach ($this->call('GET', '/api/tournaments/'.$tournamentId)['days'] as $day) {
            foreach ($day['matches'] as $match) {
                if ($match['id'] === $matchId) {
                    return $match;
                }
            }
        }
        self::fail('The match is missing from the tournament.');
    }

    private function assertStatus(int $status): void
    {
        self::assertSame($status, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<array-key, mixed>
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

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
