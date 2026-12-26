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

final class TournamentHttpTest extends WebDatabaseTestCase
{
    public function testGuestsCannotListTournaments(): void
    {
        $client = $this->createDatabaseClient();
        $client->request('GET', '/api/tournaments');

        self::assertSame(401, $client->getResponse()->getStatusCode());
    }

    public function testMasterCreatesASwissThenKnockoutTournamentAndGeneratesTheFirstRound(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-'.$suffix, UserRole::SIMPLE_PLAYER);
        $member = $this->user('member-'.$suffix, UserRole::SIMPLE_PLAYER);
        $outsider = $this->user('outsider-'.$suffix, UserRole::SIMPLE_PLAYER);
        $creator = $this->user('creator-'.$suffix, UserRole::SIMPLE_PLAYER);
        $players = [];
        for ($index = 1; $index <= 4; ++$index) {
            $player = new Player('P'.$index, 'Test', 'P'.$index.$suffix);
            if ($index === 1) {
                $player->setUser($member);
            }
            $this->em()->persist($player);
            $players[] = $player;
        }
        $this->em()->flush();

        $this->json($client, 'POST', '/api/tournaments', $this->token($creator), $this->settings([$creator->getId()]));
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $search = '/api/tournaments/user-search?q=';
        $client->request('GET', $search.'member-', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($creator)]);
        self::assertSame([], $this->payload($client));
        $client->request('GET', $search.urlencode($member->getEmail()), server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($creator)]);
        self::assertSame([$member->getId()], array_column($this->payload($client), 'id'));
        $client->request('GET', $search.'member-'.$suffix, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($master)]);
        self::assertSame([$member->getId()], array_column($this->payload($client), 'id'));

        $this->json($client, 'POST', '/api/tournaments', $this->token($master), $this->settings([$admin->getId(), $master->getId()]));
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $created = $this->payload($client);
        self::assertSame('Coupe club', $created['name']);
        self::assertSame('swiss', $created['format']);
        self::assertCount(2, $created['stages']);
        $tournamentId = $created['id'];

        $client->request('GET', '/api/tournaments/'.$tournamentId, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($outsider)]);
        self::assertSame(404, $client->getResponse()->getStatusCode());

        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
                'name' => 'Team '.$index,
                'playerIds' => [$player->getId()],
                'seeding' => $index,
            ]);
            self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        }

        $client->request('GET', '/api/tournaments/'.$tournamentId, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($member)]);
        self::assertSame(200, $client->getResponse()->getStatusCode());

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/rounds', $this->token($admin), []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $generated = $this->payload($client);
        self::assertNotEmpty($generated['days']);
        self::assertSame('swiss', $generated['days'][0]['phase']);
        self::assertSame('in_progress', $generated['stages'][0]['status']);
        self::assertCount(4, $generated['stages'][0]['ranking']['rows']);
        self::assertSame([], $generated['stages'][1]['ranking']['rows']);

        $this->json($client, 'DELETE', '/api/tournaments/'.$tournamentId, $this->token($admin), null);
        self::assertSame(204, $client->getResponse()->getStatusCode());
    }

    public function testRoundRobinKnockoutWithSixteenSinglesTeamsGeneratesSchedule(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $admin = $this->user('rr-admin-'.$suffix, UserRole::TOURNAMENT_ORGANIZER);
        $players = [];
        for ($index = 1; $index <= 16; ++$index) {
            $player = new Player('Tournoi', \sprintf('T%02d', $index), \sprintf('T%02d', $index));
            $this->em()->persist($player);
            $players[] = $player;
        }
        $this->em()->flush();

        $payload = [
            'name' => 'RR KO 16',
            'description' => null,
            'administratorUserIds' => [$admin->getId()],
            'minPlayersPerTeam' => 1,
            'maxPlayersPerTeam' => 1,
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
            'numberOfLanes' => 8,
            'excludedLaneNumbers' => [],
            'startsAt' => null,
            'endsAt' => null,
            'stages' => [
                [
                    'system' => 'round_robin',
                    'settings' => [
                        'groupCount' => 2,
                        'qualifiersPerGroup' => 2,
                        'distribution' => 'random',
                    ],
                ],
                ['system' => 'knockout', 'settings' => ['thirdPlaceMatch' => false]],
            ],
        ];

        $this->json($client, 'POST', '/api/tournaments', $this->token($admin), $payload);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $tournamentId = $this->payload($client)['id'];

        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
                'name' => 'Équipe '.($index + 1),
                'playerIds' => [$player->getId()],
                'seeding' => 0,
            ]);
            self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        }

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/rounds', $this->token($admin), []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
    }

    public function testMeleeRequiresAFollowingStage(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-'.$suffix, UserRole::MASTER);
        $this->em()->flush();
        $payload = $this->settings([$master->getId()]);
        $payload['stages'] = [['system' => 'melee', 'settings' => ['teamSize' => 2]]];
        $this->json($client, 'POST', '/api/tournaments', $this->token($master), $payload);
        self::assertSame(422, $client->getResponse()->getStatusCode());
    }

    /**
     * @param list<int> $administratorIds
     * @return array<string, mixed>
     */
    private function settings(array $administratorIds): array
    {
        return [
            'name' => 'Coupe club',
            'description' => 'Aller simple',
            'administratorUserIds' => $administratorIds,
            'minPlayersPerTeam' => 1,
            'maxPlayersPerTeam' => 2,
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
            'numberOfLanes' => 4,
            'excludedLaneNumbers' => [],
            'stages' => [
                ['system' => 'swiss', 'settings' => ['rounds' => 2, 'qualifiers' => 2]],
                ['system' => 'knockout', 'settings' => []],
            ],
        ];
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
