<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Enum\UserRole;
use App\Tests\Support\WebDatabaseTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdminTournamentHttpTest extends WebDatabaseTestCase
{
    public function testNonMasterCannotSearchTournaments(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $player = $this->user('player-'.$suffix, UserRole::SIMPLE_PLAYER);
        $this->em()->flush();
        $client->request(
            'GET',
            '/api/admin/tournaments/search?q=Cou',
            server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($player)],
        );
        self::assertSame(403, $client->getResponse()->getStatusCode());
    }

    public function testMasterSearchesTournamentsByNamePrefix(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-'.$suffix, UserRole::MASTER);
        $admin = $this->user('organizer-'.$suffix, UserRole::SIMPLE_PLAYER);
        $this->em()->flush();
        $this->json($client, 'POST', '/api/tournaments', $this->token($admin), [
            'name' => 'Coupe unique '.$suffix,
            'description' => '',
            'administratorUserIds' => [$admin->getId()],
            'minPlayersPerTeam' => 1,
            'maxPlayersPerTeam' => 2,
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
            'numberOfLanes' => 4,
            'excludedLaneNumbers' => [],
            'stages' => [
                ['system' => 'swiss', 'settings' => ['rounds' => 1]],
            ],
            'countryId' => $this->anyCountryId(),
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $tournamentId = $this->payload($client)['id'];

        $client->request(
            'GET',
            '/api/admin/tournaments/search?q=Coupe',
            server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($master)],
        );
        self::assertSame(200, $client->getResponse()->getStatusCode());
        $names = array_column($this->payload($client), 'name');
        self::assertContains('Coupe unique '.$suffix, $names);
        $ids = array_column($this->payload($client), 'id');
        self::assertContains($tournamentId, $ids);

        $client->request(
            'GET',
            '/api/admin/tournaments/search?q=x',
            server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($master)],
        );
        self::assertSame(200, $client->getResponse()->getStatusCode());
        self::assertSame([], $this->payload($client));
    }

    public function testMasterCanGrantTournamentAdminWithoutBeingMember(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-'.$suffix, UserRole::MASTER);
        $organizer = $this->user('organizer-'.$suffix, UserRole::SIMPLE_PLAYER);
        $futureAdmin = $this->user('future-'.$suffix, UserRole::SIMPLE_PLAYER);
        $this->em()->flush();
        $this->json($client, 'POST', '/api/tournaments', $this->token($organizer), [
            'name' => 'Tournoi admin '.$suffix,
            'description' => '',
            'administratorUserIds' => [$organizer->getId()],
            'minPlayersPerTeam' => 1,
            'maxPlayersPerTeam' => 2,
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
            'numberOfLanes' => 4,
            'excludedLaneNumbers' => [],
            'stages' => [
                ['system' => 'swiss', 'settings' => ['rounds' => 1]],
            ],
            'countryId' => $this->anyCountryId(),
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $tournamentId = $this->payload($client)['id'];

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/members', $this->token($master), [
            'userId' => $futureAdmin->getId(),
            'admin' => true,
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $emails = array_column($this->payload($client)['members'], 'email');
        self::assertContains($futureAdmin->getEmail(), $emails);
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