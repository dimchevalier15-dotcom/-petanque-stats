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

/** Match stats on the tournament record, only for a viewer who may open the tracked match. */
final class PlayerTournamentRecordStatsHttpTest extends WebDatabaseTestCase
{
    private KernelBrowser $client;

    private string $token = '';

    private int $userId = 0;

    public function testLinkedMatchShowsThePlayerRatesAndHidesThemFromOthers(): void
    {
        $this->signIn();
        [$playerA, $playerB, $matchId] = $this->openMatch();
        $gameId = $this->track($playerA, $playerB, $matchId);
        $this->complete($gameId, $playerA, $playerB);
        $shown = $this->matchOf($playerA, $matchId);
        self::assertSame($gameId, $shown['statsGameId']);
        self::assertEquals(50.0, $shown['shootingRate']);
        self::assertEquals(50.0, $shown['pointingRate']);

        $this->signInAsStranger();
        $hidden = $this->matchOf($playerA, $matchId);
        self::assertNull($hidden['statsGameId']);
        self::assertNull($hidden['shootingRate']);
        self::assertNull($hidden['pointingRate']);
    }

    /**
     * @return array{int, int, int}
     */
    private function openMatch(): array
    {
        $players = $this->players(2);
        $this->call('POST', '/api/tournaments', [
            'name' => 'Stats palmarès',
            'administratorUserIds' => [$this->userId],
            'minPlayersPerTeam' => 1,
            'maxPlayersPerTeam' => 1,
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
            'numberOfLanes' => 2,
            'excludedLaneNumbers' => [],
            'stages' => [['system' => 'knockout', 'settings' => ['thirdPlaceMatch' => false]]],
            'countryId' => $this->anyCountryId(),
        ]);
        self::assertSame(201, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        $tournamentId = (int) $this->payload()['id'];
        foreach ($players as $index => $playerId) {
            $this->call('POST', '/api/tournaments/'.$tournamentId.'/teams', [
                'name' => 'Team '.$index,
                'playerIds' => [$playerId],
                'seeding' => 0,
            ]);
            self::assertSame(201, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        }
        $detail = $this->call('POST', '/api/tournaments/'.$tournamentId.'/rounds', []);
        self::assertSame(201, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        $match = $detail['days'][0]['matches'][0];
        $playerOf = [];
        foreach ($detail['teams'] as $team) {
            $playerOf[$team['id']] = (int) $team['players'][0]['id'];
        }

        return [$playerOf[$match['team1']['teamId']], $playerOf[$match['team2']['teamId']], (int) $match['id']];
    }

    private function track(int $playerA, int $playerB, int $matchId): int
    {
        $created = $this->call('POST', '/api/matches', [
            'type' => 'tete_a_tete',
            'targetScore' => 13,
            'statisticsMode' => 'standard',
            'teamA' => [$playerA],
            'teamB' => [$playerB],
            'tournamentMatchId' => $matchId,
        ]);
        self::assertSame(201, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());

        return (int) $created['id'];
    }

    private function complete(int $gameId, int $playerA, int $playerB): void
    {
        $ends = [];
        foreach ([3, 3, 3, 3, 1] as $index => $points) {
            $ends[] = [
                'index' => $index + 1,
                'winner' => 'A',
                'points' => $points,
                'shots' => $index === 0 ? [
                    ['sequenceOrder' => 1, 'playerId' => $playerA, 'note' => 2, 'shotType' => 'tir'],
                    ['sequenceOrder' => 2, 'playerId' => $playerB, 'note' => 0, 'shotType' => 'point'],
                    ['sequenceOrder' => 3, 'playerId' => $playerA, 'note' => -1, 'shotType' => 'tir'],
                    ['sequenceOrder' => 4, 'playerId' => $playerA, 'note' => 1, 'shotType' => 'point'],
                    ['sequenceOrder' => 5, 'playerId' => $playerA, 'note' => 0, 'shotType' => 'point'],
                ] : [],
            ];
        }
        $this->call('POST', '/api/matches/'.$gameId.'/complete', [
            'type' => 'tete_a_tete',
            'targetScore' => 13,
            'statisticsMode' => 'standard',
            'teamA' => [$playerA],
            'teamB' => [$playerB],
            'ends' => $ends,
        ]);
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
    }

    /**
     * @return array<string, mixed>
     */
    private function matchOf(int $playerId, int $matchId): array
    {
        $record = $this->call('GET', '/api/players/'.$playerId.'/tournament-record');
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        foreach ($record['tournaments'] as $entry) {
            foreach ($entry['matches'] as $match) {
                if ($match['id'] === $matchId) {
                    return $match;
                }
            }
        }
        self::fail('The match is missing from the record.');
    }

    /**
     * @return list<int>
     */
    private function players(int $count): array
    {
        $suffix = bin2hex(random_bytes(4));
        $players = [];
        for ($index = 1; $index <= $count; ++$index) {
            $player = new Player('Record', 'S'.$index, 'S'.$index.$suffix);
            $this->em()->persist($player);
            $players[] = $player;
        }
        $this->em()->flush();

        return array_map(static fn (Player $player): int => (int) $player->getId(), $players);
    }

    private function signIn(): void
    {
        $this->client = $this->createDatabaseClient();
        $this->token = $this->tokenFor($this->user());
    }

    private function signInAsStranger(): void
    {
        $this->token = $this->tokenFor($this->user());
    }

    private function user(): User
    {
        $user = new User('record-stats-'.bin2hex(random_bytes(4)).'@test.local');
        $user->setPassword('unused');
        $user->setRole(UserRole::MASTER);
        $this->em()->persist($user);
        $this->em()->flush();
        $this->userId = (int) $user->getId();

        return $user;
    }

    private function tokenFor(User $user): string
    {
        return static::getContainer()->get(JWTEncoderInterface::class)->encode([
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
