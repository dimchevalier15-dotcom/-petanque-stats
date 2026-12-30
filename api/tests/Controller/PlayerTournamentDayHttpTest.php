<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Player;
use App\Entity\User;
use App\Enum\UserRole;
use App\Tests\Support\WebDatabaseTestCase;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class PlayerTournamentDayHttpTest extends WebDatabaseTestCase
{
    public function testGuestsCannotListTournamentDays(): void
    {
        $client = $this->createDatabaseClient();
        $client->request('GET', '/api/me/tournament-days');

        self::assertSame(401, $client->getResponse()->getStatusCode());
    }

    public function testAPlayerSeesTodaysTournamentAndTheMatchDayCard(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $admin = $this->user('day-admin-'.$suffix, UserRole::TOURNAMENT_ORGANIZER);
        $member = $this->user('day-member-'.$suffix, UserRole::SIMPLE_PLAYER);
        $outsider = $this->user('day-out-'.$suffix, UserRole::SIMPLE_PLAYER);
        $players = [];
        for ($index = 1; $index <= 4; ++$index) {
            $player = new Player('Day', 'Test', 'Day'.$index.$suffix);
            if ($index === 1) {
                $player->setUser($member);
            }
            $this->em()->persist($player);
            $players[] = $player;
        }
        $this->em()->flush();

        $today = (new DateTimeImmutable('today', new DateTimeZone('Europe/Paris')))->format('Y-m-d');
        $token = $this->token($admin);
        $this->json($client, 'POST', '/api/tournaments', $token, $this->settings([$admin->getId()], $today, $today));
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $tournamentId = $this->payload($client)['id'];
        $base = '/api/tournaments/'.$tournamentId;
        foreach ($players as $index => $player) {
            $this->json($client, 'POST', $base.'/teams', $token, [
                'name' => 'Team '.$index,
                'playerIds' => [$player->getId()],
                'seeding' => $index,
            ]);
            self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        }

        $client->request('GET', '/api/me/tournament-days', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($member)]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $listed = $this->payload($client);
        self::assertCount(1, $listed);
        self::assertSame($tournamentId, $listed[0]['id']);

        $client->request('GET', $base.'/player-day', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($member)]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame('waiting', $this->payload($client)['state']);

        $this->json($client, 'POST', $base.'/rounds', $token, []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $generated = $this->payload($client);

        $client->request('GET', $base.'/player-day', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($member)]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $day = $this->payload($client);
        self::assertContains($day['state'], ['scheduled', 'in_progress', 'bye']);
        self::assertSame($tournamentId, $day['tournamentId']);
        self::assertSame([], $day['matches']);
        if ($day['state'] !== 'bye') {
            self::assertNotEmpty($day['opponents']);
            self::assertIsInt($day['laneNumber']);
            self::assertNotEmpty($day['scout']);
            self::assertSame([], $day['scout'][0]['againstMe']);
            self::assertArrayHasKey('currentDay', $day);
            self::assertIsArray($day['currentDay']);
            self::assertCount(1, $day['currentDay']['matches']);
            self::assertTrue($day['currentDay']['matches'][0]['viewerCanEditScore']);
            self::assertIsInt($day['currentDay']['matches'][0]['team1']['teamId']);
            self::assertIsInt($day['currentDay']['matches'][0]['team2']['teamId']);
            self::assertNotEmpty($day['teams']);
            self::assertNotEmpty($day['teams'][0]['players']);
            self::assertArrayHasKey('id', $day['teams'][0]['players'][0]);
        }

        foreach ($generated['days'][0]['matches'] as $match) {
            $this->json($client, 'PATCH', $base.'/matches/'.$match['id'].'/score', $token, ['score1' => 13, 'score2' => 7]);
            self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        }
        $this->json($client, 'POST', $base.'/rounds', $token, []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $client->request('GET', $base.'/player-day', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($member)]);
        $after = $this->payload($client);
        self::assertNotEmpty($after['matches']);
        self::assertArrayHasKey('scoreFor', $after['matches'][0]);
        self::assertArrayHasKey('opponents', $after['matches'][0]);
        self::assertNotEmpty($after['matches'][0]['opponentName']);
        if ($after['state'] !== 'bye') {
            self::assertNotEmpty($after['scout'][0]['results']);
        }

        $client->request('GET', $base.'/player-day', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($outsider)]);
        self::assertSame(404, $client->getResponse()->getStatusCode());
    }

    public function testATournamentOutsideTodaysDatesIsHidden(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $admin = $this->user('past-admin-'.$suffix, UserRole::TOURNAMENT_ORGANIZER);
        $member = $this->user('past-member-'.$suffix, UserRole::SIMPLE_PLAYER);
        $player = new Player('Past', 'Test', 'Past'.$suffix);
        $player->setUser($member);
        $this->em()->persist($player);
        $this->em()->flush();

        $yesterday = (new DateTimeImmutable('yesterday', new DateTimeZone('Europe/Paris')))->format('Y-m-d');
        $token = $this->token($admin);
        $this->json($client, 'POST', '/api/tournaments', $token, $this->settings([$admin->getId()], $yesterday, $yesterday));
        $tournamentId = $this->payload($client)['id'];
        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $token, [
            'name' => 'Past team',
            'playerIds' => [$player->getId()],
            'seeding' => 0,
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $client->request('GET', '/api/me/tournament-days', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($member)]);
        self::assertSame([], $this->payload($client));
        $client->request('GET', '/api/tournaments/'.$tournamentId.'/player-day', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($member)]);
        self::assertSame(404, $client->getResponse()->getStatusCode());
    }

    public function testAByeAppearsInTheMatchDayHistory(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $admin = $this->user('bye-admin-'.$suffix, UserRole::TOURNAMENT_ORGANIZER);
        $members = [];
        $players = [];
        for ($index = 1; $index <= 3; ++$index) {
            $member = $this->user('bye-member-'.$index.'-'.$suffix, UserRole::SIMPLE_PLAYER);
            $player = new Player('Bye', 'Test', 'Bye'.$index.$suffix);
            $player->setUser($member);
            $this->em()->persist($player);
            $members[] = $member;
            $players[] = $player;
        }
        $this->em()->flush();

        $today = (new DateTimeImmutable('today', new DateTimeZone('Europe/Paris')))->format('Y-m-d');
        $token = $this->token($admin);
        $this->json($client, 'POST', '/api/tournaments', $token, $this->settings([$admin->getId()], $today, $today));
        $tournamentId = $this->payload($client)['id'];
        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $token, [
                'name' => 'Bye team '.$index,
                'playerIds' => [$player->getId()],
                'seeding' => $index,
            ]);
        }
        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/rounds', $token, []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $byeSeen = false;
        foreach ($members as $member) {
            $client->request('GET', '/api/tournaments/'.$tournamentId.'/player-day', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($member)]);
            self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
            $day = $this->payload($client);
            foreach ($day['matches'] as $match) {
                if (($match['bye'] ?? false) === true) {
                    $byeSeen = true;
                    self::assertSame('bye', $day['state']);
                }
            }
        }
        self::assertTrue($byeSeen);
    }

    public function testAgainstMeIncludesMatchesFromOtherTournaments(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $admin = $this->user('h2h-admin-'.$suffix, UserRole::TOURNAMENT_ORGANIZER);
        $member = $this->user('h2h-member-'.$suffix, UserRole::SIMPLE_PLAYER);
        $rivalUser = $this->user('h2h-rival-'.$suffix, UserRole::SIMPLE_PLAYER);
        $memberPlayer = new Player('H2h', 'Me', 'H2hMe'.$suffix);
        $rivalPlayer = new Player('H2h', 'Rival', 'H2hRival'.$suffix);
        $memberPlayer->setUser($member);
        $rivalPlayer->setUser($rivalUser);
        $this->em()->persist($memberPlayer);
        $this->em()->persist($rivalPlayer);
        $this->em()->flush();

        $today = (new DateTimeImmutable('today', new DateTimeZone('Europe/Paris')))->format('Y-m-d');
        $yesterday = (new DateTimeImmutable('yesterday', new DateTimeZone('Europe/Paris')))->format('Y-m-d');
        $token = $this->token($admin);

        $this->json($client, 'POST', '/api/tournaments', $token, $this->settings([$admin->getId()], $yesterday, $yesterday, 'Ancien duel'));
        $pastId = $this->payload($client)['id'];
        $this->seedDuel($client, $token, $pastId, $memberPlayer->getId(), $rivalPlayer->getId());
        $this->json($client, 'POST', '/api/tournaments/'.$pastId.'/rounds', $token, []);
        $past = $this->payload($client);
        $this->json($client, 'PATCH', '/api/tournaments/'.$pastId.'/matches/'.$past['days'][0]['matches'][0]['id'].'/score', $token, ['score1' => 13, 'score2' => 4]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $this->json($client, 'POST', '/api/tournaments', $token, $this->settings([$admin->getId()], $today, $today, 'Duel du jour'));
        $todayId = $this->payload($client)['id'];
        $this->seedDuel($client, $token, $todayId, $memberPlayer->getId(), $rivalPlayer->getId());
        $this->json($client, 'POST', '/api/tournaments/'.$todayId.'/rounds', $token, []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $client->request('GET', '/api/tournaments/'.$todayId.'/player-day', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($member)]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $day = $this->payload($client);
        self::assertNotEmpty($day['scout'][0]['againstMe']);
        self::assertSame('Ancien duel', $day['scout'][0]['againstMe'][0]['tournamentName']);
        self::assertSame([], $day['matches']);
    }

    public function testAPlayerWhoUnlinksFromATournamentNoLongerSeesItToday(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $admin = $this->user('unlink-admin-'.$suffix, UserRole::TOURNAMENT_ORGANIZER);
        $member = $this->user('unlink-member-'.$suffix, UserRole::SIMPLE_PLAYER);
        $player = new Player('Unlink', 'Test', 'Unlink'.$suffix);
        $player->setUser($member);
        $this->em()->persist($player);
        $this->em()->flush();

        $today = (new DateTimeImmutable('today', new DateTimeZone('Europe/Paris')))->format('Y-m-d');
        $token = $this->token($admin);
        $this->json($client, 'POST', '/api/tournaments', $token, $this->settings([$admin->getId()], $today, $today));
        $tournamentId = $this->payload($client)['id'];
        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $token, [
            'name' => 'Unlink team',
            'playerIds' => [$player->getId()],
            'seeding' => 0,
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $memberToken = $this->token($member);
        $client->request('GET', '/api/me/tournament-days', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$memberToken]);
        self::assertCount(1, $this->payload($client));

        $this->json($client, 'PUT', '/api/tournaments/'.$tournamentId.'/participation', $memberToken, ['counted' => false]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $client->request('GET', '/api/me/tournament-days', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$memberToken]);
        self::assertSame([], $this->payload($client));
        $client->request('GET', '/api/tournaments/'.$tournamentId.'/player-day', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$memberToken]);
        self::assertSame(404, $client->getResponse()->getStatusCode());
    }

    /**
     * @param list<int> $administratorIds
     * @return array<string, mixed>
     */
    private function seedDuel(KernelBrowser $client, string $token, int $tournamentId, int $memberId, int $rivalId): void
    {
        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $token, [
            'name' => 'Me',
            'playerIds' => [$memberId],
            'seeding' => 0,
        ]);
        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $token, [
            'name' => 'Rival',
            'playerIds' => [$rivalId],
            'seeding' => 1,
        ]);
    }

    private function settings(array $administratorIds, string $startsAt, string $endsAt, string $name = 'Jour J'): array
    {
        return [
            'name' => $name,
            'administratorUserIds' => $administratorIds,
            'minPlayersPerTeam' => 1,
            'maxPlayersPerTeam' => 1,
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
            'numberOfLanes' => 4,
            'excludedLaneNumbers' => [],
            'startsAt' => $startsAt,
            'endsAt' => $endsAt,
            'stages' => [
                ['system' => 'swiss', 'settings' => ['rounds' => 2, 'qualifiers' => 2]],
            ],
            'countryId' => $this->anyCountryId(),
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
