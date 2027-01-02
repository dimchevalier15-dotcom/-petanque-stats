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

final class PlayerTournamentHighlightsHttpTest extends WebDatabaseTestCase
{
    private KernelBrowser $client;

    private string $token = '';

    private int $userId = 0;

    public function testGuestsCannotReadHighlights(): void
    {
        $client = $this->createDatabaseClient();
        $client->request('GET', '/api/players/1/tournament-record/highlights');

        self::assertSame(401, $client->getResponse()->getStatusCode());
    }

    public function testUnknownPlayerIsNotFound(): void
    {
        $this->signIn();
        $this->call('GET', '/api/players/999999999/tournament-record/highlights');

        self::assertSame(404, $this->client->getResponse()->getStatusCode());
    }

    public function testInvalidRegistrationIsRejected(): void
    {
        $this->signIn();
        $this->call('GET', '/api/players/1/tournament-record/highlights?registrations=nope');

        self::assertSame(422, $this->client->getResponse()->getStatusCode());
    }

    public function testFannyAndCloseScoresAreCountedFromFinishedMatches(): void
    {
        $this->signIn();
        $players = $this->players(2);
        $this->playSingles($players, 13, 0);
        $this->playSingles($players, 13, 12);

        $winner = $this->highlights($players[0]);
        self::assertSame(2, $winner['matches']);
        self::assertSame(1, $winner['fannyFor']);
        self::assertSame(0, $winner['fannyAgainst']);
        self::assertSame(1, $winner['thirteenTwelveWon']);
        self::assertSame(1, $winner['closeWon']);
        self::assertSame(2, $winner['finalsWon']);
        self::assertSame(2, $winner['unbeatenTournaments']);
        self::assertTrue($winner['badges'][0]['unlocked']);

        $loser = $this->highlights($players[1]);
        self::assertSame(1, $loser['fannyAgainst']);
        self::assertSame(1, $loser['thirteenTwelveLost']);
        self::assertSame(0, $loser['unbeatenTournaments']);
    }

    public function testUnrecordedTournamentsStayOutUnlessAsked(): void
    {
        $this->signIn();
        $players = $this->players(2);
        $id = $this->playSingles($players, 13, 0);
        $this->markUnrecorded($id);

        $hidden = $this->highlights($players[0]);
        self::assertSame(0, $hidden['matches']);

        $shown = $this->call('GET', '/api/players/'.$players[0].'/tournament-record/highlights?registrations=unrecorded');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame(1, $shown['fannyFor']);
    }

    /**
     * @return array<string, mixed>
     */
    private function highlights(int $playerId): array
    {
        $payload = $this->call('GET', '/api/players/'.$playerId.'/tournament-record/highlights');
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());

        return $payload;
    }

    /**
     * @param list<int> $players
     */
    private function playSingles(array $players, int $winnerScore, int $loserScore): int
    {
        $this->call('POST', '/api/tournaments', [
            'name' => 'Highlights',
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
        $id = (int) $this->payload()['id'];
        $winningTeamId = 0;
        foreach ($players as $index => $playerId) {
            $detail = $this->call('POST', '/api/tournaments/'.$id.'/teams', [
                'name' => 'Team '.$index,
                'playerIds' => [$playerId],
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
        for ($round = 0; $round < 6; ++$round) {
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
                        'score1' => $homeWins ? $winnerScore : $loserScore,
                        'score2' => $homeWins ? $loserScore : $winnerScore,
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
            $player = new Player('Highlight', 'P'.$index, 'H'.$index.$suffix);
            $this->em()->persist($player);
            $players[] = $player;
        }
        $this->em()->flush();

        return array_map(static fn (Player $player): int => (int) $player->getId(), $players);
    }

    private function signIn(): void
    {
        $this->client = $this->createDatabaseClient();
        $user = new User('highlight-'.bin2hex(random_bytes(4)).'@test.local');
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