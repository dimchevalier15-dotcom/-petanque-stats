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
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class TournamentSuperMeleeRosterHttpTest extends WebDatabaseTestCase
{
    public function testSuperMeleeRosterStaysEditableAfterAScoredRound(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-'.$suffix, UserRole::MASTER);
        $players = [];
        for ($index = 1; $index <= 6; ++$index) {
            $player = new Player('Paul', 'M'.$index.$suffix, 'Polo'.$index);
            $this->em()->persist($player);
            $players[] = $player;
        }
        $this->em()->flush();

        $this->json($client, 'POST', '/api/tournaments', $this->token($master), [
            'name' => 'Super mêlée club',
            'administratorUserIds' => [$master->getId()],
            'minPlayersPerTeam' => 2,
            'maxPlayersPerTeam' => 2,
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
            'numberOfLanes' => 4,
            'excludedLaneNumbers' => [],
            'stages' => [['system' => 'super_melee', 'settings' => ['teamSize' => 2, 'rounds' => 3]]],
            'countryId' => $this->anyCountryId(),
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $tournamentId = $this->payload($client)['id'];

        foreach (array_slice($players, 0, 4) as $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/melee-players', $this->token($master), [
                'playerId' => $player->getId(),
            ]);
            self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        }

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/rounds', $this->token($master), []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $started = $this->payload($client);
        self::assertSame('in_progress', $started['status']);
        self::assertNotEmpty($started['days'][0]['matches']);

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/melee-players', $this->token($master), [
            'playerId' => $players[4]->getId(),
        ]);
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('melee_round_open', $this->payload($client)['error']);

        $this->json($client, 'DELETE', '/api/tournaments/'.$tournamentId.'/melee-players/'.$players[0]->getId(), $this->token($master), null);
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('melee_round_open', $this->payload($client)['error']);

        $scoreUri = '/api/tournaments/'.$tournamentId.'/matches/'.$started['days'][0]['matches'][0]['id'].'/score';
        $this->json($client, 'PATCH', $scoreUri, $this->token($master), ['score1' => 9, 'score2' => null, 'live' => true]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame('in_progress', $this->payload($client)['status']);

        // Both live scores are in, but the match is not finished: the round stays open.
        $this->json($client, 'PATCH', $scoreUri, $this->token($master), ['score1' => 9, 'score2' => 4, 'live' => true]);
        self::assertSame('in_progress', $this->payload($client)['status']);
        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/melee-players', $this->token($master), [
            'playerId' => $players[4]->getId(),
        ]);
        self::assertSame('melee_round_open', $this->payload($client)['error']);

        foreach ($started['days'][0]['matches'] as $match) {
            $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$match['id'].'/score', $this->token($master), [
                'score1' => 13,
                'score2' => 7,
            ]);
            self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        }

        // A late live update does not reopen a finished match.
        $this->json($client, 'PATCH', $scoreUri, $this->token($master), ['score1' => 2, 'score2' => 1, 'live' => true]);
        self::assertSame('finished', $this->payload($client)['status']);
        self::assertSame(13, $this->payload($client)['score1']);

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/melee-players', $this->token($master), [
            'playerId' => $players[4]->getId(),
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $afterAdd = $this->payload($client);
        self::assertCount(5, $this->activeMeleePlayers($afterAdd));

        $this->json($client, 'DELETE', '/api/tournaments/'.$tournamentId.'/melee-players/'.$players[0]->getId(), $this->token($master), null);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $afterRemove = $this->payload($client);
        self::assertCount(4, $this->activeMeleePlayers($afterRemove));
        $remainingIds = array_map(static fn (array $player): int => $player['id'], $this->activeMeleePlayers($afterRemove));
        self::assertNotContains($players[0]->getId(), $remainingIds);
        self::assertContains($players[4]->getId(), $remainingIds);
        $withdrawn = array_values(array_filter(
            $afterRemove['meleePlayers'],
            static fn (array $player): bool => $player['id'] === $players[0]->getId(),
        ));
        self::assertCount(1, $withdrawn);
        self::assertTrue($withdrawn[0]['withdrawn']);
        $rankingIds = array_map(static fn (array $row): int => $row['teamId'], $afterRemove['ranking']['rows']);
        self::assertContains($players[0]->getId(), $rankingIds);
        self::assertContains($players[4]->getId(), $rankingIds);
        self::assertNotEmpty($afterRemove['days'][0]['matches'][0]['team1']['name']);

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/rounds', $this->token($master), []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $second = $this->payload($client);
        self::assertCount(2, $second['days']);
        $secondRoundNames = [];
        foreach ($second['days'][1]['matches'] as $match) {
            $secondRoundNames[] = $match['team1']['name'];
            $secondRoundNames[] = $match['team2']['name'];
        }
        $joined = implode(' ', $secondRoundNames);
        self::assertStringNotContainsString('M1'.$suffix, $joined);
        self::assertStringContainsString('M5'.$suffix.' P.', $joined);
        $secondRankingIds = array_map(static fn (array $row): int => $row['teamId'], $second['ranking']['rows']);
        self::assertContains($players[0]->getId(), $secondRankingIds);
    }

    /**
     * @param array<string, mixed> $payload
     * @return list<array<string, mixed>>
     */
    private function activeMeleePlayers(array $payload): array
    {
        return array_values(array_filter(
            $payload['meleePlayers'] ?? [],
            static fn (array $player): bool => ($player['withdrawn'] ?? false) !== true,
        ));
    }

    public function testRegularMeleeRosterStaysLockedAfterTheDraw(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-'.$suffix, UserRole::MASTER);
        $players = [];
        for ($index = 1; $index <= 5; ++$index) {
            $player = new Player('R'.$index, 'Melee', 'R'.$index.$suffix);
            $this->em()->persist($player);
            $players[] = $player;
        }
        $this->em()->flush();

        $this->json($client, 'POST', '/api/tournaments', $this->token($master), [
            'name' => 'Mêlée club',
            'administratorUserIds' => [$master->getId()],
            'minPlayersPerTeam' => 2,
            'maxPlayersPerTeam' => 2,
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
            'numberOfLanes' => 4,
            'excludedLaneNumbers' => [],
            'stages' => [
                ['system' => 'melee', 'settings' => ['teamSize' => 2]],
                ['system' => 'swiss', 'settings' => ['rounds' => 2, 'qualifiers' => 2]],
            ],
            'countryId' => $this->anyCountryId(),
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $tournamentId = $this->payload($client)['id'];

        foreach (array_slice($players, 0, 4) as $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/melee-players', $this->token($master), [
                'playerId' => $player->getId(),
            ]);
            self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        }

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/rounds', $this->token($master), []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/melee-players', $this->token($master), [
            'playerId' => $players[4]->getId(),
        ]);
        self::assertSame(409, $client->getResponse()->getStatusCode());
        self::assertSame('melee_roster_locked', $this->payload($client)['error']);
    }

    private function user(string $prefix, UserRole $role): User
    {
        $user = new User($prefix.'@test.local');
        $user->setPassword($this->hasher()->hashPassword($user, 'password123'));
        $user->setRole($role);
        $this->em()->persist($user);

        return $user;
    }

    private function token(User $user): string
    {
        return $this->jwt()->encode([
            'username' => $user->getEmail(),
            'sub' => (string) $user->getId(),
        ]);
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function json(KernelBrowser $client, string $method, string $uri, string $token, ?array $body = null): void
    {
        $server = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ];
        $client->request($method, $uri, server: $server, content: $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(KernelBrowser $client): array
    {
        $decoded = json_decode((string) $client->getResponse()->getContent(), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function hasher(): UserPasswordHasherInterface
    {
        return static::getContainer()->get(UserPasswordHasherInterface::class);
    }

    private function jwt(): JWTEncoderInterface
    {
        return static::getContainer()->get(JWTEncoderInterface::class);
    }

    private function suffix(): string
    {
        return bin2hex(random_bytes(4));
    }
}
