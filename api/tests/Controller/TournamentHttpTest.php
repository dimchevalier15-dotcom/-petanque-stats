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

    public function testOnlyTheMasterCreatesATournamentAndOnlyMembersCanReadIt(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-'.$suffix, UserRole::SIMPLE_PLAYER);
        $member = $this->user('member-'.$suffix, UserRole::SIMPLE_PLAYER);
        $outsider = $this->user('outsider-'.$suffix, UserRole::SIMPLE_PLAYER);
        $player = new Player('Lea', 'Martin', 'Lea'.$suffix);
        $player->setUser($member);
        $this->em()->persist($player);
        $this->em()->flush();

        $this->json($client, 'POST', '/api/tournaments', $this->token($outsider), $this->settings([$admin->getId()]));
        self::assertSame(403, $client->getResponse()->getStatusCode());

        $this->json($client, 'POST', '/api/tournaments', $this->token($master), $this->settings([$admin->getId(), $master->getId()]));
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $created = $this->payload($client);
        self::assertSame('Coupe club', $created['name']);
        self::assertSame('championship_single_playoffs_8', $created['format']);
        self::assertTrue($created['viewerIsAdmin']);
        $tournamentId = $created['id'];

        $client->request('GET', '/api/tournaments/'.$tournamentId, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($outsider)]);
        self::assertSame(404, $client->getResponse()->getStatusCode());

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
            'name' => 'Lea',
            'playerIds' => [$player->getId()],
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $rosterMembers = $this->payload($client)['members'];
        self::assertIsArray($rosterMembers);
        self::assertNotContains($member->getId(), array_column($rosterMembers, 'userId'));

        $client->request('GET', '/api/tournaments/'.$tournamentId, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($member)]);
        self::assertSame(200, $client->getResponse()->getStatusCode());
        self::assertNull($this->payload($client)['members']);

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/days', $this->token($member), [
            'absentTeamIds' => [],
            'fakeTeamNames' => [],
            'excludedLaneNumbers' => [],
        ]);
        self::assertSame(403, $client->getResponse()->getStatusCode());

        $client->request('GET', '/api/tournaments', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($member)]);
        $listed = $this->payload($client);
        self::assertSame($tournamentId, $listed[0]['id']);
        $client->request('GET', '/api/tournaments', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($outsider)]);
        self::assertSame([], $this->payload($client));

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/members', $this->token($admin), [
            'userId' => $outsider->getId(),
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $admins = $this->payload($client)['members'];
        self::assertIsArray($admins);
        $added = array_values(array_filter(
            $admins,
            static fn (mixed $row): bool => is_array($row) && $row['userId'] === $outsider->getId(),
        ));
        self::assertCount(1, $added);
        self::assertTrue($added[0]['admin']);

        $client->request('GET', '/api/tournaments/'.$tournamentId, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($outsider)]);
        self::assertSame(200, $client->getResponse()->getStatusCode());
        self::assertTrue($this->payload($client)['viewerIsAdmin']);
    }

    public function testTournamentOrganizerCanCreateATournamentWithoutMasterAccess(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $organizer = $this->user('organizer-'.$suffix, UserRole::TOURNAMENT_ORGANIZER);
        $admin = $this->user('admin-organizer-'.$suffix, UserRole::SIMPLE_PLAYER);
        $this->em()->flush();

        $this->json($client, 'GET', '/api/tournaments/user-search?q='.rawurlencode(substr($admin->getEmail(), 0, 8)), $this->token($organizer));
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $this->json($client, 'POST', '/api/tournaments', $this->token($organizer), $this->settings([(int) $admin->getId(), (int) $organizer->getId()]));
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertTrue($this->payload($client)['viewerIsAdmin']);
    }

    public function testTeamLimitsAndAPlayerCanJoinSeveralTournamentsButNotTwoTeams(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-teams-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-teams-'.$suffix, UserRole::SIMPLE_PLAYER);
        $playerUser = $this->user('player-teams-'.$suffix, UserRole::SIMPLE_PLAYER);
        $player = new Player('Lea', 'Martin', 'Lea'.$suffix);
        $player->setUser($playerUser);
        $other = new Player('Noa', 'Bernard', 'Noa'.$suffix);
        $this->em()->persist($player);
        $this->em()->persist($other);
        $this->em()->flush();
        $first = $this->createTournament($client, $master, [$admin->getId()], 1, 2);
        $second = $this->createTournament($client, $master, [$admin->getId()], 1, 2);

        $this->json($client, 'POST', '/api/tournaments/'.$first.'/teams', $this->token($admin), [
            'name' => ' ',
            'playerIds' => [],
        ]);
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('team_name_required', $this->payload($client)['error']);

        $this->json($client, 'POST', '/api/tournaments/'.$first.'/teams', $this->token($admin), [
            'name' => 'A',
            'playerIds' => [$player->getId(), $other->getId()],
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $teamId = $this->payload($client)['teams'][0]['id'];
        $members = $this->payload($client)['members'];
        self::assertIsArray($members);
        self::assertNotContains($playerUser->getId(), array_column($members, 'userId'));
        $client->request('GET', '/api/tournaments/'.$first, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($playerUser)]);
        self::assertSame(200, $client->getResponse()->getStatusCode());

        $this->json($client, 'POST', '/api/tournaments/'.$first.'/teams', $this->token($admin), [
            'name' => 'B',
            'playerIds' => [$player->getId()],
        ]);
        self::assertSame(409, $client->getResponse()->getStatusCode());
        self::assertSame('player_already_assigned', $this->payload($client)['error']);

        $this->json($client, 'POST', '/api/tournaments/'.$second.'/teams', $this->token($admin), [
            'name' => 'Ailleurs',
            'playerIds' => [$player->getId()],
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $this->json($client, 'DELETE', '/api/tournaments/'.$first.'/teams/'.$teamId.'/players/'.$other->getId(), $this->token($admin));
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertCount(1, $this->payload($client)['teams'][0]['players']);
    }

    public function testATeamCanBeNamedWithoutPlayersOrNamedFromItsPlayers(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-roster-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-roster-'.$suffix, UserRole::SIMPLE_PLAYER);
        $lea = new Player('Lea', 'Martin', 'Lea'.$suffix);
        $noa = new Player('Noa', 'Bernard', 'Noa'.$suffix);
        $extra = new Player('Ida', 'Roy', 'Ida'.$suffix);
        $overflow = new Player('Lou', 'Petit', 'Lou'.$suffix);
        $this->em()->persist($lea);
        $this->em()->persist($noa);
        $this->em()->persist($extra);
        $this->em()->persist($overflow);
        $this->em()->flush();
        $tournamentId = $this->createTournament($client, $master, [$admin->getId()], 2, 2);

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
            'name' => 'Les voisins',
            'playerIds' => [],
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $named = $this->payload($client)['teams'][0];
        self::assertSame('Les voisins', $named['name']);
        self::assertSame([], $named['players']);

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams/'.$named['id'].'/players', $this->token($admin), [
            'playerId' => $lea->getId(),
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
            'name' => '',
            'playerIds' => [$noa->getId()],
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $fromPlayer = null;
        foreach ($this->payload($client)['teams'] as $team) {
            if ($team['customName'] === '') {
                $fromPlayer = $team;
            }
        }
        self::assertIsArray($fromPlayer);
        self::assertSame('Noa'.$suffix, $fromPlayer['name']);

        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/teams/'.$fromPlayer['id'], $this->token($admin), [
            'name' => 'Régularisée',
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $renamed = $this->teamById($this->payload($client)['teams'], $fromPlayer['id']);
        self::assertSame('Régularisée', $renamed['name']);

        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/teams/'.$named['id'], $this->token($admin), [
            'name' => '',
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame('Lea'.$suffix, $this->teamById($this->payload($client)['teams'], $named['id'])['name']);

        $this->json($client, 'DELETE', '/api/tournaments/'.$tournamentId.'/teams/'.$named['id'].'/players/'.$lea->getId(), $this->token($admin));
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('team_name_required', $this->payload($client)['error']);

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams/'.$named['id'].'/players', $this->token($admin), [
            'playerId' => $extra->getId(),
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams/'.$named['id'].'/players', $this->token($admin), [
            'playerId' => $overflow->getId(),
        ]);
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('team_size', $this->payload($client)['error']);
    }

    public function testTeamsCannotBeAddedOnceTheFirstRoundExists(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-lock-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-lock-'.$suffix, UserRole::SIMPLE_PLAYER);
        $this->em()->flush();
        $tournamentId = $this->createTournament($client, $master, [$admin->getId()], 1, 2, [
            'format' => 'knockout',
            'numberOfLanes' => 1,
            'name' => 'Lock '.$suffix,
        ]);
        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
            'name' => 'Une',
            'playerIds' => [],
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $teamId = $this->payload($client)['teams'][0]['id'];
        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
            'name' => 'Deux',
            'playerIds' => [],
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/rounds', $this->token($admin), []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
            'name' => 'Trois',
            'playerIds' => [],
        ]);
        self::assertSame(409, $client->getResponse()->getStatusCode());
        self::assertSame('teams_locked', $this->payload($client)['error']);

        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/teams/'.$teamId, $this->token($admin), [
            'name' => 'Une bis',
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame('Une bis', $this->teamById($this->payload($client)['teams'], $teamId)['name']);
    }

    public function testPublicTournamentDetailIsReadableWithoutAccount(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-public-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-public-'.$suffix, UserRole::SIMPLE_PLAYER);
        $this->em()->flush();

        $tournamentId = $this->createTournament($client, $master, [$admin->getId()], 1, 2);
        $client->request('GET', '/api/tournaments/'.$tournamentId, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($admin)]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $publicUuid = $this->payload($client)['publicUuid'];
        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
            $publicUuid,
        );

        $client->request('GET', '/api/public/tournaments/'.$publicUuid);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $public = $this->payload($client);
        self::assertSame($tournamentId, $public['id']);
        self::assertFalse($public['viewerIsAdmin']);
        self::assertNull($public['viewerTeamId']);
        self::assertNull($public['members']);

        $client->request('GET', '/api/public/tournaments/00000000-0000-4000-8000-000000000000');
        self::assertSame(404, $client->getResponse()->getStatusCode());
    }

    public function testRosterPlayerGainsTournamentAccessAfterLinkingAccount(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-link-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-link-'.$suffix, UserRole::SIMPLE_PLAYER);
        $latecomer = $this->user('late-link-'.$suffix, UserRole::SIMPLE_PLAYER);
        $placeholder = new Player('Tom', 'Durand', 'Tom'.$suffix);
        $teammate = new Player('Eva', 'Petit', 'Eva'.$suffix);
        $this->em()->persist($placeholder);
        $this->em()->persist($teammate);
        $this->em()->flush();

        $tournamentId = $this->createTournament($client, $master, [$admin->getId()], 1, 2);

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
            'name' => 'Doubles',
            'playerIds' => [$placeholder->getId(), $teammate->getId()],
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $members = $this->payload($client)['members'];
        self::assertIsArray($members);
        self::assertEmpty(array_filter(
            $members,
            static fn (mixed $member): bool => is_array($member) && $member['userId'] === $latecomer->getId(),
        ));

        $client->request('GET', '/api/tournaments', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($latecomer)]);
        self::assertSame([], $this->payload($client));

        $this->json($client, 'POST', '/api/account/player/link', $this->token($latecomer), [
            'playerId' => $placeholder->getId(),
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $client->request('GET', '/api/tournaments', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($latecomer)]);
        $listed = $this->payload($client);
        self::assertCount(1, $listed);
        self::assertSame($tournamentId, $listed[0]['id']);

        $client->request('GET', '/api/tournaments/'.$tournamentId, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($latecomer)]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
    }

    public function testChampionshipGenerationIsUniqueAndIdempotent(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-days-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-days-'.$suffix, UserRole::SIMPLE_PLAYER);
        $playerUser = $this->user('player-days-'.$suffix, UserRole::SIMPLE_PLAYER);
        $otherMember = $this->user('other-days-'.$suffix, UserRole::SIMPLE_PLAYER);
        $linked = new Player('Ines', 'Roy', 'Ines'.$suffix);
        $linked->setUser($playerUser);
        $this->em()->persist($linked);
        $players = [$linked];
        for ($index = 0; $index < 3; ++$index) {
            $players[] = new Player('P'.$index, 'Nom', 'P'.$index.$suffix);
            $this->em()->persist($players[$index + 1]);
        }
        $players[1]->setUser($otherMember);
        $this->em()->flush();
        $tournamentId = $this->createTournament($client, $master, [$admin->getId()], 1, 2, [
            'numberOfLanes' => 3,
            'excludedLaneNumbers' => [2],
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
        ]);
        $teamIds = [];
        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
                'name' => 'Equipe '.$index,
                'playerIds' => [$player->getId()],
            ]);
            self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
            $teamIds[] = $this->payload($client)['teams'][$index]['id'];
        }

        $pairs = [];
        $dayIds = [];
        for ($dayNumber = 1; $dayNumber <= 3; ++$dayNumber) {
            $before = $this->dayCount($client, $admin, $tournamentId);
            $day = $this->generate($client, $admin, $tournamentId, ['excludedLaneNumbers' => [2]]);
            self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
            self::assertSame($before + 1, $this->dayCount($client, $admin, $tournamentId));
            self::assertCount(2, $day['matches']);
            $usedTeams = [];
            foreach ($day['matches'] as $match) {
                self::assertContains($match['laneNumber'], [1, 3, 4]);
                self::assertNotSame(2, $match['laneNumber']);
                $pair = $this->pairKey($match['team1']['teamId'], $match['team2']['teamId']);
                self::assertArrayNotHasKey($pair, $pairs);
                $pairs[$pair] = true;
                self::assertArrayNotHasKey($match['team1']['teamId'], $usedTeams);
                self::assertArrayNotHasKey($match['team2']['teamId'], $usedTeams);
                $usedTeams[$match['team1']['teamId']] = true;
                $usedTeams[$match['team2']['teamId']] = true;
            }
            $dayIds[] = $day['id'];
        }
        self::assertCount(6, $pairs);
        $this->generate($client, $admin, $tournamentId, []);
        self::assertSame(409, $client->getResponse()->getStatusCode());
        self::assertSame('no_valid_pairing', $this->payload($client)['error']);
        self::assertSame(3, $this->dayCount($client, $admin, $tournamentId));

        $detail = $this->show($client, $admin, $tournamentId);
        $foreignMatch = null;
        foreach ($detail['days'][0]['matches'] as $match) {
            $playing = [$match['team1']['teamId'], $match['team2']['teamId']];
            if (!in_array($teamIds[1], $playing, true)) {
                $foreignMatch = $match;
                break;
            }
        }
        self::assertIsArray($foreignMatch);
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$foreignMatch['id'].'/score', $this->token($otherMember), [
            'score1' => 13,
            'score2' => 0,
        ]);
        self::assertSame(403, $client->getResponse()->getStatusCode());
        $playerView = $this->show($client, $playerUser, $tournamentId);
        $ownMatch = $this->matchForTeam($playerView['days'][0]['matches'], $teamIds[0]);
        self::assertTrue($ownMatch['highlighted']);
        self::assertSame($ownMatch['id'], $playerView['days'][0]['matches'][0]['id']);
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$ownMatch['id'].'/score', $this->token($playerUser), [
            'score1' => 14,
            'score2' => 0,
        ]);
        self::assertSame(400, $client->getResponse()->getStatusCode());
        self::assertArrayHasKey('score1', $this->payload($client)['errors']);
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$ownMatch['id'].'/score', $this->token($playerUser), [
            'score1' => 8,
            'score2' => 3,
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$ownMatch['id'].'/score', $this->token($playerUser), [
            'score1' => 10,
            'score2' => 10,
        ]);
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('draws_not_allowed', $this->payload($client)['error']);
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$ownMatch['id'].'/score', $this->token($admin), [
            'score1' => 13,
            'score2' => 8,
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/days/'.$dayIds[0].'/close', $this->token($admin));
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame('closed', $this->payload($client)['status']);
        $closedView = $this->show($client, $playerUser, $tournamentId);
        $closedMatch = $this->matchForTeam($closedView['days'][0]['matches'], $teamIds[0]);
        self::assertFalse($closedMatch['viewerCanEditScore']);
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$closedMatch['id'].'/score', $this->token($playerUser), [
            'score1' => 13,
            'score2' => 1,
        ]);
        self::assertSame(403, $client->getResponse()->getStatusCode());
        self::assertSame('day_closed', $this->payload($client)['error']);
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$closedMatch['id'].'/score', $this->token($admin), [
            'score1' => 13,
            'score2' => 2,
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $secondDay = $this->show($client, $admin, $tournamentId)['days'][1];
        $replacement = $this->show($client, $admin, $tournamentId)['days'][2]['matches'][0];
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$secondDay['matches'][0]['id'].'/teams', $this->token($admin), [
            'team1Id' => $replacement['team1']['teamId'],
            'team2Id' => $replacement['team2']['teamId'],
        ]);
        self::assertSame(409, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame('duplicate_pairing', $this->payload($client)['error']);
        self::assertSame(
            $secondDay['matches'][0]['team1']['teamId'],
            $this->show($client, $admin, $tournamentId)['days'][1]['matches'][0]['team1']['teamId'],
        );

        $usedLanes = array_map(static fn (array $match): int => $match['laneNumber'], $secondDay['matches']);
        $freeLane = array_values(array_diff([1, 3, 4], $usedLanes))[0];
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$secondDay['matches'][0]['id'].'/lane', $this->token($admin), [
            'laneNumber' => 2,
        ]);
        self::assertSame(422, $client->getResponse()->getStatusCode());
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$secondDay['matches'][0]['id'].'/lane', $this->token($admin), [
            'laneNumber' => $freeLane,
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame($freeLane, $this->payload($client)['laneNumber']);
    }

    public function testAdminSavesAllTeamAndLaneChangesOfADayAtOnce(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-batch-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-batch-'.$suffix, UserRole::SIMPLE_PLAYER);
        $member = $this->user('member-batch-'.$suffix, UserRole::SIMPLE_PLAYER);
        $players = [];
        for ($index = 0; $index < 4; ++$index) {
            $players[] = new Player('B'.$index, 'Nom', 'B'.$index.$suffix);
            $this->em()->persist($players[$index]);
        }
        $players[0]->setUser($member);
        $this->em()->flush();

        $tournamentId = $this->createTournament($client, $master, [$admin->getId()], 1, 2, [
            'numberOfLanes' => 3,
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
        ]);
        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
                'name' => 'Lot '.$index,
                'playerIds' => [$player->getId()],
            ]);
            self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        }
        $day = $this->generate($client, $admin, $tournamentId, []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        [$first, $second] = $day['matches'];
        $url = '/api/tournaments/'.$tournamentId.'/days/'.$day['id'].'/matches';

        $swap = [
            ['matchId' => $first['id'], 'team1Id' => $first['team1']['teamId'], 'team2Id' => $second['team1']['teamId'], 'laneNumber' => $second['laneNumber']],
            ['matchId' => $second['id'], 'team1Id' => $first['team2']['teamId'], 'team2Id' => $second['team2']['teamId'], 'laneNumber' => $first['laneNumber']],
        ];
        $this->json($client, 'PUT', $url, $this->token($member), ['matches' => $swap]);
        self::assertSame(403, $client->getResponse()->getStatusCode());
        $this->json($client, 'PUT', $url, $this->token($admin), ['matches' => []]);
        self::assertSame(400, $client->getResponse()->getStatusCode());

        $this->json($client, 'PUT', $url, $this->token($admin), ['matches' => $swap]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $saved = [];
        foreach ($this->payload($client)['days'][0]['matches'] as $match) {
            $saved[$match['id']] = $match;
        }
        self::assertSame($second['team1']['teamId'], $saved[$first['id']]['team2']['teamId']);
        self::assertSame($first['team2']['teamId'], $saved[$second['id']]['team1']['teamId']);
        self::assertSame($second['laneNumber'], $saved[$first['id']]['laneNumber']);
        self::assertSame($first['laneNumber'], $saved[$second['id']]['laneNumber']);

        $this->json($client, 'PUT', $url, $this->token($admin), ['matches' => [
            ['matchId' => $first['id'], 'team1Id' => $first['team1']['teamId'], 'team2Id' => $first['team2']['teamId']],
            ['matchId' => $second['id'], 'team1Id' => $first['team1']['teamId'], 'team2Id' => $second['team2']['teamId']],
        ]]);
        self::assertSame(409, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame('team_already_playing', $this->payload($client)['error']);
        $unchanged = $this->show($client, $admin, $tournamentId)['days'][0]['matches'];
        $byId = [];
        foreach ($unchanged as $match) {
            $byId[$match['id']] = $match;
        }
        self::assertSame($saved[$second['id']]['team1']['teamId'], $byId[$second['id']]['team1']['teamId']);
        self::assertSame($saved[$second['id']]['laneNumber'], $byId[$second['id']]['laneNumber']);

        $this->json($client, 'PUT', $url, $this->token($admin), ['matches' => [
            ['matchId' => $first['id'], 'laneNumber' => 99],
        ]]);
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('lane_unavailable', $this->payload($client)['error']);

        $this->json($client, 'PUT', $url, $this->token($admin), ['matches' => [
            ['matchId' => $first['id'], 'laneNumber' => $saved[$second['id']]['laneNumber']],
        ]]);
        self::assertSame(409, $client->getResponse()->getStatusCode());
        self::assertSame('lane_taken', $this->payload($client)['error']);

        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$first['id'].'/score', $this->token($admin), [
            'score1' => 0,
            'score2' => 0,
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $match = array_values(array_filter(
            $this->show($client, $admin, $tournamentId)['days'][0]['matches'],
            static fn (array $item): bool => $item['id'] === $first['id'],
        ))[0];
        self::assertSame(0, $match['score1']);
        self::assertSame(0, $match['score2']);
        $double = array_values(array_filter(
            $this->show($client, $admin, $tournamentId)['ranking']['rows'],
            static fn (array $row): bool => $row['losses'] === 1,
        ));
        self::assertCount(2, $double);
        foreach ($double as $row) {
            self::assertSame(0, $row['points']);
            self::assertSame(0, $row['draws']);
        }
    }

    public function testTeamsCanBeAddedAgainOnceTheOnlyDayIsDeleted(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-reopen-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-reopen-'.$suffix, UserRole::SIMPLE_PLAYER);
        $players = [];
        for ($index = 0; $index < 3; ++$index) {
            $players[] = new Player('R'.$index, 'Nom', 'R'.$index.$suffix);
            $this->em()->persist($players[$index]);
        }
        $this->em()->flush();
        $tournamentId = $this->createTournament($client, $master, [$admin->getId()], 1, 2, [
            'numberOfLanes' => 3,
            'pointsForWin' => 1,
            'pointsForDraw' => 0,
            'drawsAllowed' => false,
        ]);
        foreach ([0, 1] as $index) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
                'name' => 'Reopen '.$index,
                'playerIds' => [$players[$index]->getId()],
            ]);
            self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        }
        $day = $this->generate($client, $admin, $tournamentId, []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
            'name' => 'Too late',
            'playerIds' => [$players[2]->getId()],
        ]);
        self::assertSame(409, $client->getResponse()->getStatusCode());
        self::assertSame('teams_locked', $this->payload($client)['error']);

        $this->json($client, 'DELETE', '/api/tournaments/'.$tournamentId.'/days/'.$day['id'], $this->token($admin));
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame('upcoming', $this->payload($client)['status']);
        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
            'name' => 'Back again',
            'playerIds' => [$players[2]->getId()],
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
    }

    public function testScoreCanBeClearedOnAChampionshipMatch(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-clear-score-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-clear-score-'.$suffix, UserRole::SIMPLE_PLAYER);
        $players = [];
        for ($index = 0; $index < 2; ++$index) {
            $players[] = new Player('C'.$index, 'Nom', 'C'.$index.$suffix);
            $this->em()->persist($players[$index]);
        }
        $this->em()->flush();
        $tournamentId = $this->createTournament($client, $master, [$admin->getId()], 1, 2, ['numberOfLanes' => 2]);
        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
                'name' => 'Equipe '.$index,
                'playerIds' => [$player->getId()],
            ]);
        }
        $day = $this->generate($client, $admin, $tournamentId, []);
        $match = $day['matches'][0];
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$match['id'].'/score', $this->token($admin), [
            'score1' => 13,
            'score2' => 7,
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame('finished', $this->payload($client)['status']);

        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$match['id'].'/score', $this->token($admin), [
            'clear' => true,
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $cleared = $this->payload($client);
        self::assertNull($cleared['score1']);
        self::assertNull($cleared['score2']);
        self::assertSame('scheduled', $cleared['status']);
        self::assertSame('generated', $this->show($client, $admin, $tournamentId)['days'][0]['status']);
    }

    public function testAdminCanDeleteAnUnstartedChampionshipDay(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-delete-day-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-delete-day-'.$suffix, UserRole::SIMPLE_PLAYER);
        $players = [];
        for ($index = 0; $index < 2; ++$index) {
            $players[] = new Player('D'.$index, 'Nom', 'D'.$index.$suffix);
            $this->em()->persist($players[$index]);
        }
        $this->em()->flush();
        $tournamentId = $this->createTournament($client, $master, [$admin->getId()], 1, 2, ['numberOfLanes' => 2]);
        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
                'name' => 'Equipe '.$index,
                'playerIds' => [$player->getId()],
            ]);
        }
        $day = $this->generate($client, $admin, $tournamentId, []);
        self::assertTrue($day['deletable']);

        $this->json($client, 'DELETE', '/api/tournaments/'.$tournamentId.'/days/'.$day['id'], $this->token($admin));
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame([], array_values(array_filter(
            $this->payload($client)['days'],
            static fn (array $entry): bool => $entry['phase'] === 'championship',
        )));

        $regenerated = $this->generate($client, $admin, $tournamentId, []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame(1, $regenerated['number']);

        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$regenerated['matches'][0]['id'].'/score', $this->token($admin), [
            'score1' => 13,
            'score2' => 5,
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $this->json($client, 'DELETE', '/api/tournaments/'.$tournamentId.'/days/'.$regenerated['id'], $this->token($admin));
        self::assertSame(409, $client->getResponse()->getStatusCode());
        self::assertSame('day_already_started', $this->payload($client)['error']);
    }

    public function testAdminCanDeleteATournamentAndAMemberCannot(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-delete-tournament-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-delete-tournament-'.$suffix, UserRole::SIMPLE_PLAYER);
        $member = $this->user('member-delete-tournament-'.$suffix, UserRole::SIMPLE_PLAYER);
        $players = [];
        for ($index = 0; $index < 2; ++$index) {
            $players[] = new Player('Del'.$index, 'Nom', 'Del'.$index.$suffix);
            $this->em()->persist($players[$index]);
        }
        $players[0]->setUser($member);
        $this->em()->flush();
        $tournamentId = $this->createTournament($client, $master, [$admin->getId()], 1, 2, ['numberOfLanes' => 2]);
        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
                'name' => 'Equipe '.$index,
                'playerIds' => [$player->getId()],
            ]);
            self::assertSame(201, $client->getResponse()->getStatusCode());
        }
        $day = $this->generate($client, $admin, $tournamentId, []);
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$day['matches'][0]['id'].'/score', $this->token($admin), [
            'score1' => 13,
            'score2' => 7,
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode());
        $publicUuid = $this->show($client, $admin, $tournamentId)['publicUuid'];

        $this->json($client, 'DELETE', '/api/tournaments/'.$tournamentId, $this->token($member));
        self::assertSame(403, $client->getResponse()->getStatusCode());

        $client->request('GET', '/api/tournaments/'.$tournamentId, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($admin)]);
        self::assertSame(200, $client->getResponse()->getStatusCode());

        $this->json($client, 'DELETE', '/api/tournaments/'.$tournamentId, $this->token($admin));
        self::assertSame(204, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $client->request('GET', '/api/tournaments/'.$tournamentId, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($admin)]);
        self::assertSame(404, $client->getResponse()->getStatusCode());
        $client->request('GET', '/api/public/tournaments/'.$publicUuid);
        self::assertSame(404, $client->getResponse()->getStatusCode());
        $client->request('GET', '/api/tournaments', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token($admin)]);
        $ids = array_map(static fn (array $row): int => $row['id'], $this->payload($client));
        self::assertNotContains($tournamentId, $ids);
    }

    public function testAdminCanCreateCatchUpMatchCountedInChampionship(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-catch-up-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-catch-up-'.$suffix, UserRole::SIMPLE_PLAYER);
        $players = [];
        for ($index = 0; $index < 4; ++$index) {
            $players[] = new Player('U'.$index, 'Nom', 'U'.$index.$suffix);
            $this->em()->persist($players[$index]);
        }
        $this->em()->flush();
        $tournamentId = $this->createTournament($client, $master, [$admin->getId()], 1, 2, ['numberOfLanes' => 4]);
        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
                'name' => 'Equipe '.$index,
                'playerIds' => [$player->getId()],
            ]);
        }
        $teams = $this->show($client, $admin, $tournamentId)['teams'];

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/catch-up-matches', $this->token($admin), [
            'team1Id' => $teams[0]['id'],
            'team2Id' => $teams[1]['id'],
            'laneNumber' => 1,
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $detail = $this->payload($client);
        $catchUp = array_values(array_filter(
            $detail['days'],
            static fn (array $day): bool => $day['phase'] === 'catch_up',
        ));
        self::assertCount(1, $catchUp);
        self::assertCount(1, $catchUp[0]['matches']);
        self::assertSame('championship', $catchUp[0]['matches'][0]['phase']);
        self::assertFalse($catchUp[0]['readyToClose']);

        $matchId = $catchUp[0]['matches'][0]['id'];
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$matchId.'/score', $this->token($admin), [
            'score1' => 13,
            'score2' => 9,
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/catch-up-matches', $this->token($admin), [
            'team1Id' => $teams[0]['id'],
            'team2Id' => $teams[1]['id'],
            'laneNumber' => 2,
        ]);
        self::assertSame(409, $client->getResponse()->getStatusCode());
        self::assertSame('duplicate_pairing', $this->payload($client)['error']);

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/catch-up-matches', $this->token($admin), [
            'team1Id' => $teams[2]['id'],
            'team2Id' => $teams[3]['id'],
            'laneNumber' => 2,
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertCount(2, array_values(array_filter(
            $this->payload($client)['days'],
            static fn (array $day): bool => $day['phase'] === 'catch_up',
        ))[0]['matches']);
    }

    public function testAdminCanDeleteAnUnscoredCatchUpMatch(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-catch-up-del-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-catch-up-del-'.$suffix, UserRole::SIMPLE_PLAYER);
        $players = [];
        for ($index = 0; $index < 2; ++$index) {
            $players[] = new Player('V'.$index, 'Nom', 'V'.$index.$suffix);
            $this->em()->persist($players[$index]);
        }
        $this->em()->flush();
        $tournamentId = $this->createTournament($client, $master, [$admin->getId()], 1, 2, ['numberOfLanes' => 2]);
        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
                'name' => 'Equipe '.$index,
                'playerIds' => [$player->getId()],
            ]);
        }
        $teams = $this->show($client, $admin, $tournamentId)['teams'];
        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/catch-up-matches', $this->token($admin), [
            'team1Id' => $teams[0]['id'],
            'team2Id' => $teams[1]['id'],
            'laneNumber' => 1,
        ]);
        $matchId = array_values(array_filter(
            $this->payload($client)['days'],
            static fn (array $day): bool => $day['phase'] === 'catch_up',
        ))[0]['matches'][0]['id'];

        $this->json($client, 'DELETE', '/api/tournaments/'.$tournamentId.'/matches/'.$matchId, $this->token($admin));
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame([], array_values(array_filter(
            $this->payload($client)['days'],
            static fn (array $day): bool => $day['phase'] === 'catch_up',
        )));
    }

    public function testFictionalMatchesDoNotAffectTheRankingAndADayCanCloseWithoutThem(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-fake-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-fake-'.$suffix, UserRole::SIMPLE_PLAYER);
        $players = [];
        for ($index = 0; $index < 2; ++$index) {
            $players[] = new Player('F'.$index, 'Nom', 'F'.$index.$suffix);
            $this->em()->persist($players[$index]);
        }
        $this->em()->flush();
        $tournamentId = $this->createTournament($client, $master, [$admin->getId()], 1, 2, ['numberOfLanes' => 2]);
        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
                'name' => 'Reelle '.$index,
                'playerIds' => [$player->getId()],
            ]);
        }
        $first = $this->generate($client, $admin, $tournamentId, []);
        $realMatch = $first['matches'][0];
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$realMatch['id'].'/score', $this->token($admin), [
            'score1' => 13,
            'score2' => 8,
        ]);
        $rankingBefore = $this->show($client, $admin, $tournamentId)['ranking'];
        $second = $this->generate($client, $admin, $tournamentId, ['fakeTeamNames' => ['Amical']]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertTrue($second['matches'][0]['fictional']);
        self::assertTrue($second['readyToClose']);
        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/days/'.$second['id'].'/close', $this->token($admin));
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$second['matches'][0]['id'].'/score', $this->token($admin), [
            'score1' => 13,
            'score2' => 0,
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame($rankingBefore, $this->show($client, $admin, $tournamentId)['ranking']);
    }

    public function testPlayoffsFollowTheBracketAndDoNotChangeTheChampionshipRanking(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-ko-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-ko-'.$suffix, UserRole::SIMPLE_PLAYER);
        $players = [];
        for ($index = 0; $index < 8; ++$index) {
            $players[] = new Player('K'.$index, 'Nom', 'K'.$index.$suffix);
            $this->em()->persist($players[$index]);
        }
        $this->em()->flush();
        $tournamentId = $this->createTournament($client, $master, [$admin->getId()], 1, 1, ['numberOfLanes' => 4]);
        $teamIds = [];
        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
                'name' => 'KO '.$index,
                'playerIds' => [$player->getId()],
            ]);
            $teamIds[] = $this->payload($client)['teams'][$index]['id'];
        }
        sort($teamIds);
        for ($round = 0; $round < 7; ++$round) {
            $day = $this->generate($client, $admin, $tournamentId, []);
            self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
            foreach ($day['matches'] as $match) {
                $score1 = $match['team1']['teamId'] < $match['team2']['teamId'] ? 13 : 0;
                $score2 = 13 - $score1;
                $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$match['id'].'/score', $this->token($admin), [
                    'score1' => $score1,
                    'score2' => $score2,
                ]);
                self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
            }
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/days/'.$day['id'].'/close', $this->token($admin));
            self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        }
        $ranking = $this->show($client, $admin, $tournamentId)['ranking'];
        self::assertSame($teamIds, array_map(static fn (array $row): int => $row['teamId'], $ranking['rows']));

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/playoffs', $this->token($admin));
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $quarters = array_values(array_filter(
            $this->payload($client)['days'],
            static fn (array $day): bool => ($day['playoffRound'] ?? null) === 'quarter',
        ));
        self::assertCount(1, $quarters);
        $pairs = [];
        foreach ($quarters[0]['matches'] as $match) {
            $ids = [$match['team1']['teamId'], $match['team2']['teamId']];
            sort($ids);
            $pairs[] = $ids[0].'-'.$ids[1];
        }
        sort($pairs);
        $expected = [
            $teamIds[0].'-'.$teamIds[7],
            $teamIds[1].'-'.$teamIds[6],
            $teamIds[2].'-'.$teamIds[5],
            $teamIds[3].'-'.$teamIds[4],
        ];
        sort($expected);
        self::assertSame($expected, $pairs);

        foreach ($quarters[0]['matches'] as $match) {
            $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$match['id'].'/score', $this->token($admin), [
                'score1' => 13,
                'score2' => 7,
            ]);
        }
        $semis = array_values(array_filter(
            $this->show($client, $admin, $tournamentId)['days'],
            static fn (array $day): bool => ($day['playoffRound'] ?? null) === 'semi',
        ));
        foreach ($semis[0]['matches'] as $match) {
            self::assertNotNull($match['team1']['teamId']);
            self::assertNotNull($match['team2']['teamId']);
            $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$match['id'].'/score', $this->token($admin), [
                'score1' => 13,
                'score2' => 9,
            ]);
        }
        $finalDay = array_values(array_filter(
            $this->show($client, $admin, $tournamentId)['days'],
            static fn (array $day): bool => ($day['playoffRound'] ?? null) === 'final',
        ))[0];
        self::assertNotNull($finalDay['matches'][0]['team1']['teamId']);
        self::assertNotNull($finalDay['matches'][0]['team2']['teamId']);
        self::assertSame($ranking, $this->show($client, $admin, $tournamentId)['ranking']);
    }

    public function testPlayoffsCanStartWithFewerThanEightTeamsAndIncompleteChampionshipDays(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-six-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-six-'.$suffix, UserRole::SIMPLE_PLAYER);
        $players = [];
        for ($index = 0; $index < 6; ++$index) {
            $players[] = new Player('S'.$index, 'Nom', 'S'.$index.$suffix);
            $this->em()->persist($players[$index]);
        }
        $this->em()->flush();
        $tournamentId = $this->createTournament($client, $master, [$admin->getId()], 1, 1, ['numberOfLanes' => 2]);
        $teamIds = [];
        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/teams', $this->token($admin), [
                'name' => 'Six '.$index,
                'playerIds' => [$player->getId()],
            ]);
            $teamIds[] = $this->payload($client)['teams'][$index]['id'];
        }
        $day = $this->generate($client, $admin, $tournamentId, []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $scored = $day['matches'][0];
        $this->json($client, 'PATCH', '/api/tournaments/'.$tournamentId.'/matches/'.$scored['id'].'/score', $this->token($admin), [
            'score1' => 13,
            'score2' => 5,
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertTrue($day['readyToClose']);
        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/days/'.$day['id'].'/close', $this->token($admin));
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $detail = $this->show($client, $admin, $tournamentId);
        self::assertCount(6, array_filter(
            $detail['ranking']['rows'],
            static fn (array $row): bool => $row['qualifiedForPlayoffs'],
        ));

        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/playoffs', $this->token($admin));
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $payload = $this->payload($client);
        $quarters = array_values(array_filter(
            $payload['days'],
            static fn (array $item): bool => ($item['playoffRound'] ?? null) === 'quarter',
        ));
        self::assertCount(1, $quarters);
        self::assertCount(2, $quarters[0]['matches']);
        $pairs = [];
        foreach ($quarters[0]['matches'] as $match) {
            $ids = [$match['team1']['teamId'], $match['team2']['teamId']];
            sort($ids);
            $pairs[] = $ids[0].'-'.$ids[1];
        }
        sort($pairs);
        $rankedTeamIds = array_map(
            static fn (array $row): int => $row['teamId'],
            $detail['ranking']['rows'],
        );
        $expected = [
            $rankedTeamIds[2].'-'.$rankedTeamIds[5],
            $rankedTeamIds[3].'-'.$rankedTeamIds[4],
        ];
        sort($expected);
        self::assertSame($expected, $pairs);

        $semis = array_values(array_filter(
            $payload['days'],
            static fn (array $item): bool => ($item['playoffRound'] ?? null) === 'semi',
        ));
        self::assertCount(1, $semis);
        $semiTeams = [];
        foreach ($semis[0]['matches'] as $match) {
            if ($match['team1']['teamId'] !== null) {
                $semiTeams[] = $match['team1']['teamId'];
            }
            if ($match['team2']['teamId'] !== null) {
                $semiTeams[] = $match['team2']['teamId'];
            }
        }
        sort($semiTeams);
        self::assertSame([$rankedTeamIds[0], $rankedTeamIds[1]], $semiTeams);
    }

    public function testEachFormatIsStoredAndInvalidConfigurationsAreRejected(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-formats-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-formats-'.$suffix, UserRole::SIMPLE_PLAYER);
        $member = $this->user('member-formats-'.$suffix, UserRole::SIMPLE_PLAYER);
        $outsider = $this->user('outsider-formats-'.$suffix, UserRole::SIMPLE_PLAYER);
        $linked = new Player('Ida', 'Roy', 'Ida'.$suffix);
        $linked->setUser($member);
        $this->em()->persist($linked);
        $this->em()->flush();

        $this->json($client, 'POST', '/api/tournaments', $this->token($outsider), $this->settings([$admin->getId()], [
            'format' => 'iba_swiss',
            'swissRounds' => 4,
        ]));
        self::assertSame(403, $client->getResponse()->getStatusCode());

        $legacy = $this->show($client, $admin, $this->createTournament($client, $master, [$admin->getId()], 1, 2));
        self::assertSame('championship_single_playoffs_8', $legacy['format']);
        self::assertNull($legacy['swissRounds']);
        self::assertSame(8, $legacy['playoffQualifiers']);
        self::assertNull($legacy['rules']);
        self::assertFalse($legacy['drawsAllowed']);
        self::assertSame(0, $legacy['pointsForDraw']);

        $created = [
            'swiss_playoffs' => ['swissRounds' => 5, 'playoffQualifiers' => 4],
            'knockout' => [],
            'knockout_full_ranking' => ['swissRounds' => 9, 'playoffQualifiers' => 8],
            'iba_swiss' => ['swissRounds' => 6, 'rules' => '  Tirage au sort à 9 h.  '],
            'masters' => ['swissRounds' => 3, 'playoffQualifiers' => 4],
        ];
        $ids = [];
        foreach ($created as $format => $overrides) {
            $ids[$format] = $this->createTournament($client, $master, [$admin->getId()], 2, 3, array_merge([
                'name' => $format,
                'format' => $format,
            ], $overrides));
            $detail = $this->show($client, $admin, $ids[$format]);
            self::assertSame($format, $detail['format']);
            self::assertFalse($detail['drawsAllowed']);
            self::assertSame(0, $detail['pointsForDraw']);
        }

        $swiss = $this->show($client, $admin, $ids['swiss_playoffs']);
        self::assertSame(5, $swiss['swissRounds']);
        self::assertSame(4, $swiss['playoffQualifiers']);
        self::assertNull($swiss['rules']);

        $knockout = $this->show($client, $admin, $ids['knockout']);
        self::assertNull($knockout['swissRounds']);
        self::assertNull($knockout['playoffQualifiers']);
        $full = $this->show($client, $admin, $ids['knockout_full_ranking']);
        self::assertNull($full['swissRounds']);
        self::assertNull($full['playoffQualifiers']);
        $iba = $this->show($client, $admin, $ids['iba_swiss']);
        self::assertSame(6, $iba['swissRounds']);
        self::assertNull($iba['playoffQualifiers']);
        self::assertSame('Tirage au sort à 9 h.', $iba['rules']);

        $this->json($client, 'POST', '/api/tournaments', $this->token($master), $this->settings([$admin->getId()], [
            'name' => 'Swiss trop court',
            'format' => 'swiss_playoffs',
            'swissRounds' => 0,
            'playoffQualifiers' => 8,
        ]));
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('invalid_swiss_rounds', $this->payload($client)['error']);

        $this->json($client, 'POST', '/api/tournaments', $this->token($master), $this->settings([$admin->getId()], [
            'name' => 'Tableau incohérent',
            'format' => 'swiss_playoffs',
            'swissRounds' => 4,
            'playoffQualifiers' => 6,
        ]));
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('invalid_playoff_qualifiers', $this->payload($client)['error']);

        $this->json($client, 'POST', '/api/tournaments', $this->token($master), $this->settings([$admin->getId()], [
            'name' => 'Nuls refusés',
            'drawsAllowed' => true,
        ]));
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('draws_not_allowed', $this->payload($client)['error']);

        $this->json($client, 'POST', '/api/tournaments', $this->token($master), $this->settings([$admin->getId()], [
            'name' => 'Points de nul',
            'pointsForDraw' => 1,
        ]));
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('invalid_settings', $this->payload($client)['error']);

        $this->json($client, 'POST', '/api/tournaments/'.$legacy['id'].'/teams', $this->token($admin), [
            'name' => 'Lecteur',
            'playerIds' => [$linked->getId()],
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $update = $this->settings([$admin->getId()], ['rules' => 'Les parties se jouent en 13 points.']);
        unset($update['administratorUserIds']);
        $this->json($client, 'PUT', '/api/tournaments/'.$legacy['id'], $this->token($member), $update);
        self::assertSame(403, $client->getResponse()->getStatusCode());
        $this->json($client, 'PUT', '/api/tournaments/'.$legacy['id'], $this->token($admin), $update);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame('Les parties se jouent en 13 points.', $this->payload($client)['rules']);
        self::assertSame('championship_single_playoffs_8', $this->payload($client)['format']);
        self::assertFalse($this->payload($client)['drawsAllowed']);

        $this->json($client, 'POST', '/api/tournaments/'.$ids['knockout'].'/days', $this->token($admin), [
            'absentTeamIds' => [],
            'fakeTeamNames' => [],
            'excludedLaneNumbers' => [],
        ]);
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('format_not_ready', $this->payload($client)['error']);
    }

    public function testNewFormatsGenerateRoundsWithoutChangingChampionshipDays(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-rounds-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-rounds-'.$suffix, UserRole::SIMPLE_PLAYER);
        $member = $this->user('member-rounds-'.$suffix, UserRole::SIMPLE_PLAYER);
        $players = [];
        for ($index = 0; $index < 4; ++$index) {
            $players[] = new Player('R'.$index, 'Nom', 'R'.$index.$suffix);
            $this->em()->persist($players[$index]);
        }
        $players[0]->setUser($member);
        $this->em()->flush();

        $knockoutId = $this->createTournament($client, $master, [$admin->getId()], 1, 2, [
            'format' => 'knockout',
            'numberOfLanes' => 1,
            'name' => 'KO '.$suffix,
        ]);
        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$knockoutId.'/teams', $this->token($admin), [
                'name' => 'KO '.$index,
                'playerIds' => [$player->getId()],
            ]);
            self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        }

        $this->json($client, 'POST', '/api/tournaments/'.$knockoutId.'/rounds', $this->token($member), []);
        self::assertSame(403, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $this->json($client, 'POST', '/api/tournaments/'.$knockoutId.'/rounds', $this->token($admin), []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $detail = $this->payload($client);
        $round = $detail['days'][0];
        self::assertSame('knockout', $round['phase']);
        self::assertCount(2, $round['matches']);
        self::assertSame($round['matches'][0]['laneNumber'], $round['matches'][1]['laneNumber']);
        self::assertNotSame($round['matches'][0]['wave'], $round['matches'][1]['wave']);
        self::assertSame([], $detail['ranking']['rows']);

        $this->json($client, 'POST', '/api/tournaments/'.$knockoutId.'/rounds', $this->token($admin), []);
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('round_not_ready', $this->payload($client)['error']);

        $this->json($client, 'PATCH', '/api/tournaments/'.$knockoutId.'/matches/'.$round['matches'][0]['id'].'/score', $this->token($admin), [
            'score1' => 5,
            'score2' => 5,
        ]);
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('draws_not_allowed', $this->payload($client)['error']);

        foreach ($round['matches'] as $match) {
            $this->json($client, 'PATCH', '/api/tournaments/'.$knockoutId.'/matches/'.$match['id'].'/score', $this->token($admin), [
                'score1' => 13,
                'score2' => 7,
            ]);
            self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        }
        $this->json($client, 'POST', '/api/tournaments/'.$knockoutId.'/rounds', $this->token($admin), []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $finalDay = null;
        foreach ($this->payload($client)['days'] as $day) {
            if ($day['playoffRound'] === 'final') {
                $finalDay = $day;
            }
        }
        self::assertNotNull($finalDay);
        self::assertCount(1, $finalDay['matches']);
        $finalMatch = $finalDay['matches'][0];
        $this->json($client, 'PATCH', '/api/tournaments/'.$knockoutId.'/matches/'.$finalMatch['id'].'/score', $this->token($admin), [
            'score1' => 13,
            'score2' => 4,
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode());
        $ranking = $this->show($client, $admin, $knockoutId)['ranking']['rows'];
        $places = array_column($ranking, 'position');
        sort($places);
        self::assertSame([1, 2, 3, 3], $places);
        $this->json($client, 'POST', '/api/tournaments/'.$knockoutId.'/rounds', $this->token($admin), []);
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('tournament_complete', $this->payload($client)['error']);
        $readyToFinish = $this->show($client, $admin, $knockoutId);
        self::assertTrue($readyToFinish['canFinish']);
        self::assertSame('in_progress', $readyToFinish['status']);
        $this->json($client, 'POST', '/api/tournaments/'.$knockoutId.'/finish', $this->token($member), []);
        self::assertSame(403, $client->getResponse()->getStatusCode());
        $this->json($client, 'POST', '/api/tournaments/'.$knockoutId.'/finish', $this->token($admin), []);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $finished = $this->payload($client);
        self::assertSame('finished', $finished['status']);
        self::assertFalse($finished['canFinish']);

        $swissId = $this->createTournament($client, $master, [$admin->getId()], 1, 2, [
            'format' => 'iba_swiss',
            'swissRounds' => 1,
            'numberOfLanes' => 2,
            'name' => 'Swiss '.$suffix,
        ]);
        for ($index = 0; $index < 3; ++$index) {
            $this->json($client, 'POST', '/api/tournaments/'.$swissId.'/teams', $this->token($admin), [
                'name' => 'Swiss '.$index,
                'playerIds' => [$players[$index]->getId()],
            ]);
            self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        }
        $this->json($client, 'POST', '/api/tournaments/'.$swissId.'/rounds', $this->token($admin), []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $swiss = $this->payload($client);
        self::assertCount(1, $swiss['days']);
        self::assertSame('swiss', $swiss['days'][0]['phase']);
        self::assertCount(1, $swiss['days'][0]['matches']);
        self::assertCount(1, $swiss['days'][0]['byeTeamIds']);
        $match = $swiss['days'][0]['matches'][0];
        self::assertNotContains($swiss['days'][0]['byeTeamIds'][0], [$match['team1']['teamId'], $match['team2']['teamId']]);
        $oldBye = $swiss['days'][0]['byeTeamIds'][0];
        $swapUrl = '/api/tournaments/'.$swissId.'/days/'.$swiss['days'][0]['id'].'/matches';
        $this->json($client, 'PUT', $swapUrl, $this->token($admin), [
            'matches' => [['matchId' => $match['id'], 'team1Id' => $match['team2']['teamId'], 'team2Id' => $oldBye]],
            'byeTeamIds' => [$match['team1']['teamId']],
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $swapped = $this->payload($client)['days'][0];
        self::assertSame([$match['team1']['teamId']], $swapped['byeTeamIds']);
        self::assertSame($oldBye, $swapped['matches'][0]['team2']['teamId']);
        $this->json($client, 'PUT', $swapUrl, $this->token($admin), [
            'matches' => [['matchId' => $match['id'], 'team1Id' => $match['team2']['teamId'], 'team2Id' => $oldBye]],
            'byeTeamIds' => [$oldBye],
        ]);
        self::assertSame(409, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame('team_already_playing', $this->payload($client)['error']);
        $match = $this->show($client, $admin, $swissId)['days'][0]['matches'][0];
        $this->json($client, 'PATCH', '/api/tournaments/'.$swissId.'/matches/'.$match['id'].'/score', $this->token($admin), [
            'score1' => 13,
            'score2' => 8,
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode());
        $scored = $this->show($client, $admin, $swissId);
        self::assertCount(3, $scored['ranking']['rows']);
        self::assertSame(0, $scored['ranking']['rows'][0]['draws']);
        $this->json($client, 'POST', '/api/tournaments/'.$swissId.'/rounds', $this->token($admin), []);
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('tournament_complete', $this->payload($client)['error']);
        self::assertSame([], array_values(array_filter(
            $this->show($client, $admin, $swissId)['days'],
            static fn (array $day): bool => $day['phase'] === 'playoff',
        )));

        $rankingId = $this->createTournament($client, $master, [$admin->getId()], 1, 2, [
            'format' => 'knockout_full_ranking',
            'numberOfLanes' => 2,
            'name' => 'Ranking '.$suffix,
        ]);
        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$rankingId.'/teams', $this->token($admin), [
                'name' => 'Place '.$index,
                'playerIds' => [$player->getId()],
            ]);
            self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        }
        $guard = 0;
        while ($guard < 6) {
            ++$guard;
            $this->json($client, 'POST', '/api/tournaments/'.$rankingId.'/rounds', $this->token($admin), []);
            if ($client->getResponse()->getStatusCode() === 422) {
                self::assertSame('tournament_complete', $this->payload($client)['error']);
                break;
            }
            self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
            foreach ($this->payload($client)['days'] as $day) {
                foreach ($day['matches'] as $match) {
                    if ($match['score1'] !== null) {
                        continue;
                    }
                    $this->json($client, 'PATCH', '/api/tournaments/'.$rankingId.'/matches/'.$match['id'].'/score', $this->token($admin), [
                        'score1' => 13,
                        'score2' => 6,
                    ]);
                    self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
                }
            }
        }
        self::assertLessThan(6, $guard);
        $places = array_column($this->show($client, $admin, $rankingId)['ranking']['rows'], 'position');
        sort($places);
        self::assertSame([1, 2, 3, 4], $places);
    }

    public function testSlovakMastersKeepsItsOwnGroupsSeedingAndKnockout(): void
    {
        $client = $this->createDatabaseClient();
        $suffix = $this->suffix();
        $master = $this->user('master-slovak-'.$suffix, UserRole::MASTER);
        $admin = $this->user('admin-slovak-'.$suffix, UserRole::SIMPLE_PLAYER);
        $players = [];
        for ($index = 1; $index <= 6; ++$index) {
            $players[$index] = new Player('Joueur', (string) $index, 'sk'.$suffix.$index);
            $this->em()->persist($players[$index]);
        }
        $this->em()->flush();

        $this->json($client, 'POST', '/api/tournaments', $this->token($master), $this->settings([$admin->getId()], [
            'name' => 'Incohérent '.$suffix,
            'format' => 'slovak_masters',
            'minPlayersPerTeam' => 1,
            'maxPlayersPerTeam' => 1,
            'slovakGroupCount' => 2,
            'slovakTeamsPerGroup' => 8,
            'slovakQualifiersPerGroup' => 3,
            'slovakDistribution' => 'fixed_seeding',
        ]));
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('invalid_slovak_settings', $this->payload($client)['error']);

        $women = $this->createTournament($client, $master, [$admin->getId()], 1, 1, [
            'name' => 'Féminin '.$suffix,
            'format' => 'slovak_masters',
            'slovakGroupCount' => 1,
            'slovakTeamsPerGroup' => 8,
            'slovakQualifiersPerGroup' => 4,
            'slovakDistribution' => 'fixed_seeding',
        ]);
        $womenDetail = $this->show($client, $admin, $women);
        self::assertSame(1, $womenDetail['slovakGroupCount']);
        self::assertSame(8, $womenDetail['slovakTeamsPerGroup']);
        self::assertSame(4, $womenDetail['slovakQualifiersPerGroup']);
        self::assertSame('fixed_seeding', $womenDetail['slovakDistribution']);
        self::assertFalse($womenDetail['seedingLocked']);

        $men = $this->createTournament($client, $master, [$admin->getId()], 1, 1, [
            'name' => 'Masculin '.$suffix,
            'format' => 'slovak_masters',
            'slovakGroupCount' => 2,
            'slovakTeamsPerGroup' => 8,
            'slovakQualifiersPerGroup' => 2,
            'slovakDistribution' => 'random',
        ]);
        self::assertSame('random', $this->show($client, $admin, $men)['slovakDistribution']);

        $this->json($client, 'POST', '/api/tournaments/'.$women.'/teams', $this->token($admin), [
            'name' => 'Même joueur',
            'playerIds' => [$players[1]->getId()],
            'seeding' => 4,
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode());
        self::assertSame(4, $this->payload($client)['teams'][0]['seeding']);
        $this->json($client, 'POST', '/api/tournaments/'.$men.'/teams', $this->token($admin), [
            'name' => 'Même joueur',
            'playerIds' => [$players[1]->getId()],
            'seeding' => 12,
        ]);
        self::assertSame(201, $client->getResponse()->getStatusCode());
        self::assertSame(12, $this->payload($client)['teams'][0]['seeding']);
        self::assertSame(4, $this->show($client, $admin, $women)['teams'][0]['seeding']);

        $played = $this->createTournament($client, $master, [$admin->getId()], 1, 1, [
            'name' => 'Joué '.$suffix,
            'format' => 'slovak_masters',
            'numberOfLanes' => 1,
            'slovakGroupCount' => 2,
            'slovakTeamsPerGroup' => 3,
            'slovakQualifiersPerGroup' => 2,
            'slovakDistribution' => 'fixed_seeding',
        ]);
        $teamIds = [];
        foreach ($players as $index => $player) {
            $this->json($client, 'POST', '/api/tournaments/'.$played.'/teams', $this->token($admin), [
                'name' => 'T'.$index,
                'playerIds' => [$player->getId()],
                'seeding' => $index,
            ]);
            self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
            $createdTeams = $this->payload($client)['teams'];
            $teamIds[$index] = $createdTeams[array_key_last($createdTeams)]['id'];
        }
        $firstTeam = $teamIds[1];
        $this->json($client, 'PUT', '/api/tournaments/'.$played.'/teams/'.$firstTeam.'/seeding', $this->token($admin), [
            'seeding' => 20,
        ]);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $this->json($client, 'POST', '/api/tournaments/'.$played.'/rounds', $this->token($admin), []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $generated = $this->payload($client);
        self::assertTrue($generated['seedingLocked']);
        self::assertCount(3, $generated['days']);
        $groupSets = [];
        foreach ($generated['ranking']['groups'] as $group) {
            self::assertCount(3, $group['rows']);
            $ids = array_column($group['rows'], 'teamId');
            sort($ids);
            $groupSets[] = $ids;
        }
        $reloaded = $this->show($client, $admin, $played);
        $reloadedSets = [];
        foreach ($reloaded['ranking']['groups'] as $group) {
            $ids = array_column($group['rows'], 'teamId');
            sort($ids);
            $reloadedSets[] = $ids;
        }
        self::assertSame($groupSets, $reloadedSets);
        $waves = [];
        foreach ($generated['days'][0]['matches'] as $match) {
            $waves[$match['wave']] = true;
            self::assertSame(1, $match['laneNumber']);
        }
        self::assertGreaterThan(1, count($waves));

        $this->json($client, 'PUT', '/api/tournaments/'.$played.'/teams/'.$firstTeam.'/seeding', $this->token($admin), [
            'seeding' => 1,
        ]);
        self::assertSame(409, $client->getResponse()->getStatusCode());
        self::assertSame('seeding_locked', $this->payload($client)['error']);

        $this->json($client, 'POST', '/api/tournaments/'.$played.'/rounds', $this->token($admin), []);
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('round_not_ready', $this->payload($client)['error']);
        self::assertCount(3, $this->show($client, $admin, $played)['days']);

        $firstMatch = $generated['days'][0]['matches'][0];
        $this->json($client, 'PATCH', '/api/tournaments/'.$played.'/matches/'.$firstMatch['id'].'/score', $this->token($admin), [
            'score1' => 13,
            'score2' => 13,
        ]);
        self::assertSame(422, $client->getResponse()->getStatusCode());

        $seeds = [];
        foreach ($this->show($client, $admin, $played)['teams'] as $team) {
            $seeds[$team['id']] = $team['seeding'];
        }
        foreach ($this->show($client, $admin, $played)['days'] as $day) {
            if ($day['phase'] !== 'group') {
                continue;
            }
            foreach ($day['matches'] as $match) {
                $left = $match['team1']['teamId'];
                $right = $match['team2']['teamId'];
                $leftWins = $seeds[$left] > $seeds[$right];
                $this->json($client, 'PATCH', '/api/tournaments/'.$played.'/matches/'.$match['id'].'/score', $this->token($admin), [
                    'score1' => $leftWins ? 13 : 0,
                    'score2' => $leftWins ? 0 : 13,
                ]);
                self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
            }
        }
        $ranked = $this->show($client, $admin, $played);
        $qualified = [];
        foreach ($ranked['ranking']['groups'] as $group) {
            self::assertTrue($group['rows'][0]['qualifiedForPlayoffs']);
            self::assertTrue($group['rows'][1]['qualifiedForPlayoffs']);
            self::assertFalse($group['rows'][2]['qualifiedForPlayoffs']);
            $qualified[] = [$group['rows'][0]['teamId'], $group['rows'][1]['teamId']];
        }

        $this->json($client, 'POST', '/api/tournaments/'.$played.'/rounds', $this->token($admin), []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $semis = array_values(array_filter(
            $this->payload($client)['days'],
            static fn (array $day): bool => $day['playoffRound'] === 'semi',
        ));
        self::assertCount(1, $semis);
        $pairs = [];
        foreach ($semis[0]['matches'] as $match) {
            $pair = [$match['team1']['teamId'], $match['team2']['teamId']];
            sort($pair);
            $pairs[] = $pair;
        }
        $expected = [
            [$qualified[0][0], $qualified[1][1]],
            [$qualified[1][0], $qualified[0][1]],
        ];
        foreach ($expected as &$pair) {
            sort($pair);
        }
        unset($pair);
        sort($pairs);
        sort($expected);
        self::assertSame($expected, $pairs);

        foreach ($semis[0]['matches'] as $match) {
            $this->json($client, 'PATCH', '/api/tournaments/'.$played.'/matches/'.$match['id'].'/score', $this->token($admin), [
                'score1' => 13,
                'score2' => 7,
            ]);
            self::assertSame(200, $client->getResponse()->getStatusCode());
        }
        $this->json($client, 'POST', '/api/tournaments/'.$played.'/rounds', $this->token($admin), []);
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $podium = $this->payload($client)['days'];
        $finals = array_values(array_filter($podium, static fn (array $day): bool => $day['playoffRound'] === 'final'));
        $thirds = array_values(array_filter($podium, static fn (array $day): bool => $day['playoffRound'] === 'third_place'));
        self::assertCount(1, $finals);
        self::assertCount(1, $thirds);
        self::assertSame(
            [$semis[0]['matches'][0]['team1']['teamId'], $semis[0]['matches'][1]['team1']['teamId']],
            [$finals[0]['matches'][0]['team1']['teamId'], $finals[0]['matches'][0]['team2']['teamId']],
        );
        self::assertSame(
            [$semis[0]['matches'][0]['team2']['teamId'], $semis[0]['matches'][1]['team2']['teamId']],
            [$thirds[0]['matches'][0]['team1']['teamId'], $thirds[0]['matches'][0]['team2']['teamId']],
        );
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function settings(array $administratorIds, array $overrides = []): array
    {
        return array_merge([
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
        ], $overrides);
    }

    /**
     * @param list<int> $administratorIds
     * @param array<string, mixed> $overrides
     */
    private function createTournament(KernelBrowser $client, User $master, array $administratorIds, int $min, int $max, array $overrides = []): int
    {
        $this->json($client, 'POST', '/api/tournaments', $this->token($master), $this->settings($administratorIds, array_merge([
            'minPlayersPerTeam' => $min,
            'maxPlayersPerTeam' => $max,
        ], $overrides)));
        self::assertSame(201, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        return $this->payload($client)['id'];
    }

    /**
     * @param list<int> $absentTeamIds
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function generate(KernelBrowser $client, User $admin, int $tournamentId, array $extra, array $absentTeamIds = []): array
    {
        $this->json($client, 'POST', '/api/tournaments/'.$tournamentId.'/days', $this->token($admin), array_merge([
            'absentTeamIds' => $absentTeamIds,
            'fakeTeamNames' => [],
            'excludedLaneNumbers' => [],
        ], $extra));

        return $this->payload($client);
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return array<string, mixed>
     */
    private function show(KernelBrowser $client, User $user, int $tournamentId): array
    {
        $client->request('GET', '/api/tournaments/'.$tournamentId, server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->token($user),
        ]);

        return $this->payload($client);
    }

    private function dayCount(KernelBrowser $client, User $user, int $tournamentId): int
    {
        return count($this->show($client, $user, $tournamentId)['days']);
    }

    /**
     * @param list<array<string, mixed>> $matches
     * @return array<string, mixed>
     */
    private function matchForTeam(array $matches, int $teamId): array
    {
        foreach ($matches as $match) {
            if ($match['team1']['teamId'] === $teamId || $match['team2']['teamId'] === $teamId) {
                return $match;
            }
        }
        self::fail('Team match was not found.');
    }

    private function pairKey(int $left, int $right): string
    {
        return min($left, $right).'-'.max($left, $right);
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

    /**
     * @param list<array<string, mixed>> $teams
     * @return array<string, mixed>
     */
    private function teamById(array $teams, int $teamId): array
    {
        foreach ($teams as $team) {
            if ($team['id'] === $teamId) {
                return $team;
            }
        }
        self::fail('Team '.$teamId.' was not returned.');
    }
}
