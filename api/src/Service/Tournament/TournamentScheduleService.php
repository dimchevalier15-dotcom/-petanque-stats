<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Dto\Request\CreateCatchUpMatchRequest;
use App\Dto\Request\GenerateTournamentDayRequest;
use App\Dto\Request\UpdateTournamentDayMatchesRequest;
use App\Dto\Request\UpdateTournamentMatchLaneRequest;
use App\Dto\Request\UpdateTournamentMatchScoreRequest;
use App\Dto\Request\UpdateTournamentMatchTeamsRequest;
use App\Dto\Response\TournamentDayResponse;
use App\Dto\Response\TournamentDetailResponse;
use App\Dto\Response\TournamentMatchResponse;
use App\Entity\Tournament;
use App\Entity\TournamentDay;
use App\Entity\TournamentDayFakeTeam;
use App\Entity\TournamentDayTeamSlot;
use App\Entity\TournamentMatch;
use App\Entity\TournamentTeam;
use App\Entity\User;
use App\Enum\TournamentDayPhase;
use App\Enum\TournamentDayStatus;
use App\Enum\TournamentFormat;
use App\Enum\TournamentMatchPhase;
use App\Enum\TournamentPlayoffRound;
use App\Enum\TournamentStatus;
use App\Entity\TournamentChampionshipPairing;
use App\Repository\TournamentChampionshipPairingRepository;
use App\Repository\TournamentDayRepository;
use App\Repository\TournamentDayTeamSlotRepository;
use App\Repository\TournamentMatchRepository;
use App\Repository\TournamentRepository;
use App\Repository\TournamentTeamRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final class TournamentScheduleService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TournamentContext $context,
        private TournamentViewFactory $views,
        private TournamentRepository $tournaments,
        private TournamentTeamRepository $teams,
        private TournamentDayRepository $days,
        private TournamentMatchRepository $matches,
        private TournamentChampionshipPairingRepository $pairings,
        private TournamentDayTeamSlotRepository $slots,
        private TournamentLaneCatalog $lanes,
        private TournamentDayPairingPlanner $planner,
        private TournamentPlayoffBracket $bracket,
    ) {
    }

    public function ranking(User $user, int $tournamentId): \App\Dto\Response\TournamentRankingResponse
    {
        return $this->views->ranking($this->context->requireMember($user, $tournamentId));
    }

    public function generateDay(User $user, int $tournamentId, GenerateTournamentDayRequest $input): TournamentDayResponse
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($user, $tournamentId, $input): TournamentDayResponse {
                $tournament = $this->context->requireAdmin($user, $tournamentId);
                $this->tournaments->lockById((int) $tournament->getId());
                $day = $this->buildChampionshipDay($tournament, $input);
                $this->markInProgress($tournament);
                $this->entityManager->flush();

                return $this->views->day($day, $this->context->viewerTeamId($user, $tournament), true);
            });
        } catch (UniqueConstraintViolationException) {
            throw new TournamentRuleException('conflict', 'This day duplicates matches that are already planned. Nothing was saved.');
        }
    }

    public function closeDay(User $user, int $tournamentId, int $dayId): TournamentDayResponse
    {
        $tournament = $this->context->requireAdmin($user, $tournamentId);
        $day = $this->context->requireDay($tournament, $dayId);
        if ($day->getStatus() === TournamentDayStatus::CLOSED) {
            throw new TournamentRuleException('day_already_closed', 'This day is already closed.');
        }
        $day->close(new DateTimeImmutable());
        $this->entityManager->flush();

        return $this->views->day($day, $this->context->viewerTeamId($user, $tournament), true);
    }

    public function deleteDay(User $user, int $tournamentId, int $dayId): TournamentDetailResponse
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($user, $tournamentId, $dayId): TournamentDetailResponse {
                $tournament = $this->context->requireAdmin($user, $tournamentId);
                $this->tournaments->lockById((int) $tournament->getId());
                $day = $this->context->requireDay($tournament, $dayId);
                $this->assertDayDeletable($tournament, $day);
                foreach ($this->matches->findForDay($day) as $match) {
                    $this->slots->deleteForMatch($match);
                    $this->entityManager->remove($match);
                }
                $this->entityManager->remove($day);
                $this->entityManager->flush();
                $this->refreshTournamentStatus($tournament);
                $this->entityManager->flush();

                return $this->views->detail($user, $tournament);
            });
        } catch (UniqueConstraintViolationException) {
            throw new TournamentRuleException('conflict', 'This day could not be removed because other matches depend on it.', 409);
        }
    }

    public function deleteMatch(User $user, int $tournamentId, int $matchId): TournamentDetailResponse
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($user, $tournamentId, $matchId): TournamentDetailResponse {
                $tournament = $this->context->requireAdmin($user, $tournamentId);
                $this->tournaments->lockById((int) $tournament->getId());
                $match = $this->context->requireMatch($tournament, $matchId);
                $day = $match->getDay();
                if ($day->getPhase() !== TournamentDayPhase::CATCH_UP) {
                    throw new TournamentRuleException('match_not_removable', 'Only an unscored catch-up match can be removed.', 409);
                }
                if ($match->hasScore()) {
                    throw new TournamentRuleException('match_not_removable', 'Only an unscored catch-up match can be removed.', 409);
                }
                $this->slots->deleteForMatch($match);
                $pairing = $this->pairings->findOneByMatch($match);
                if ($pairing !== null) {
                    $this->entityManager->remove($pairing);
                }
                $this->entityManager->remove($match);
                $this->entityManager->flush();
                if ($this->matches->findForDay($day) === []) {
                    $this->entityManager->remove($day);
                    $this->entityManager->flush();
                }
                $this->refreshTournamentStatus($tournament);
                $this->entityManager->flush();

                return $this->views->detail($user, $tournament);
            });
        } catch (UniqueConstraintViolationException) {
            throw new TournamentRuleException('conflict', 'This match could not be removed.', 409);
        }
    }

    public function updateLane(User $user, int $tournamentId, int $matchId, UpdateTournamentMatchLaneRequest $input): TournamentMatchResponse
    {
        $tournament = $this->context->requireAdmin($user, $tournamentId);
        $match = $this->context->requireMatch($tournament, $matchId);
        $usable = $this->lanes->usableLaneNumbers($tournament->getNumberOfLanes(), $match->getDay()->getExcludedLaneNumbers());
        if (!in_array($input->laneNumber, $usable, true)) {
            throw new TournamentRuleException('lane_unavailable', 'This lane is not available for the day.', 422);
        }
        if ($this->matches->laneUsedOnDay($match->getDay(), $input->laneNumber, (int) $match->getId(), $match->getWave())) {
            throw new TournamentRuleException('lane_taken', 'This lane is already used by another match of the day.');
        }
        $match->setLaneNumber($input->laneNumber);
        $this->entityManager->flush();

        return $this->views->match($match, $this->context->viewerTeamId($user, $tournament), true);
    }

    public function updateScore(User $user, int $tournamentId, int $matchId, UpdateTournamentMatchScoreRequest $input): TournamentMatchResponse
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($user, $tournamentId, $matchId, $input): TournamentMatchResponse {
                $tournament = $this->context->requireMember($user, $tournamentId);
                $this->tournaments->lockById((int) $tournament->getId());
                $match = $this->context->requireMatch($tournament, $matchId);
                $this->assertCanScore($user, $tournament, $match);
                [$score1, $score2] = $this->validatedScore($match, $input);
                $match->recordScore($score1, $score2);
                $this->advancePlayoff($match);
                $this->refreshDayStatus($match->getDay());
                $this->refreshTournamentStatus($tournament);
                $this->entityManager->flush();

                return $this->views->match($match, $this->context->viewerTeamId($user, $tournament), $this->context->viewerIsAdmin($user, $tournament));
            });
        } catch (UniqueConstraintViolationException) {
            throw new TournamentRuleException('conflict', 'The result could not be saved because the bracket is no longer consistent. Nothing was saved.');
        }
    }

    public function updateTeams(User $user, int $tournamentId, int $matchId, UpdateTournamentMatchTeamsRequest $input): TournamentMatchResponse
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($user, $tournamentId, $matchId, $input): TournamentMatchResponse {
                $tournament = $this->context->requireAdmin($user, $tournamentId);
                $this->tournaments->lockById((int) $tournament->getId());
                $match = $this->context->requireMatch($tournament, $matchId);
                $this->replaceChampionshipTeams($tournament, $match, $input->team1Id, $input->team2Id);
                $this->entityManager->flush();

                return $this->views->match($match, $this->context->viewerTeamId($user, $tournament), true);
            });
        } catch (UniqueConstraintViolationException) {
            throw new TournamentRuleException('conflict', 'This confrontation is already planned. Nothing was saved.');
        }
    }

    /**
     * Saves every team and lane change of a day at once. The final state is validated as a whole,
     * so teams can be swapped between matches without a transient duplicate.
     */
    public function updateDayMatches(User $user, int $tournamentId, int $dayId, UpdateTournamentDayMatchesRequest $input): TournamentDetailResponse
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($user, $tournamentId, $dayId, $input): TournamentDetailResponse {
                $tournament = $this->context->requireAdmin($user, $tournamentId);
                $this->tournaments->lockById((int) $tournament->getId());
                $day = $this->context->requireDay($tournament, $dayId);
                $dayMatches = [];
                foreach ($this->matches->findForDay($day) as $match) {
                    $dayMatches[(int) $match->getId()] = $match;
                }
                $edits = $this->dayEdits($input, $dayMatches);
                $lanes = $this->validatedDayLanes($tournament, $day, $dayMatches, $edits);
                $byes = $input->byeTeamIds ?? $day->getByeTeamIds();
                $sides = $this->validatedDaySides($tournament, $day, $dayMatches, $edits, $byes);
                foreach ($lanes as $matchId => $lane) {
                    $dayMatches[$matchId]->setLaneNumber($lane);
                }
                $this->applyDaySides($day, $dayMatches, $sides);
                if ($byes !== $day->getByeTeamIds()) {
                    $day->replaceByeTeamIds($byes);
                }
                $this->entityManager->flush();

                return $this->views->detail($user, $tournament);
            });
        } catch (UniqueConstraintViolationException) {
            throw new TournamentRuleException('conflict', 'This confrontation is already planned. Nothing was saved.');
        }
    }

    public function generatePlayoffs(User $user, int $tournamentId): TournamentDetailResponse
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($user, $tournamentId): TournamentDetailResponse {
                $tournament = $this->context->requireAdmin($user, $tournamentId);
                $this->tournaments->lockById((int) $tournament->getId());
                $this->buildPlayoffs($tournament);

                return $this->views->detail($user, $tournament);
            });
        } catch (UniqueConstraintViolationException) {
            throw new TournamentRuleException('playoff_already_generated', 'The play-offs are already generated. Nothing was saved.');
        }
    }

    public function createCatchUpMatch(User $user, int $tournamentId, CreateCatchUpMatchRequest $input): TournamentDetailResponse
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($user, $tournamentId, $input): TournamentDetailResponse {
                $tournament = $this->context->requireAdmin($user, $tournamentId);
                $this->tournaments->lockById((int) $tournament->getId());
                $this->assertChampionshipFormat($tournament);
                if ($this->matches->hasPlayoffMatches($tournament)) {
                    throw new TournamentRuleException('catch_up_not_allowed', 'Catch-up matches cannot be added after the play-offs have been generated.', 409);
                }
                if ($input->team1Id === $input->team2Id) {
                    throw new TournamentRuleException('invalid_settings', 'A match needs two different teams.', 422);
                }
                $team1 = $this->context->requireTeam($tournament, $input->team1Id);
                $team2 = $this->context->requireTeam($tournament, $input->team2Id);
                $low = min($input->team1Id, $input->team2Id);
                $high = max($input->team1Id, $input->team2Id);
                if ($this->pairings->exists($tournament, $low, $high, null)) {
                    throw new TournamentRuleException('duplicate_pairing', 'These two teams are already scheduled to play in the championship.');
                }
                $day = $this->findOrCreateCatchUpDay($tournament);
                $usable = $this->lanes->usableLaneNumbers($tournament->getNumberOfLanes(), $day->getExcludedLaneNumbers());
                if (!in_array($input->laneNumber, $usable, true)) {
                    throw new TournamentRuleException('lane_unavailable', 'This lane is not available for the day.', 422);
                }
                if ($this->matches->laneUsedOnDay($day, $input->laneNumber, null, 1)) {
                    throw new TournamentRuleException('lane_taken', 'This lane is already used by another match of the day.');
                }
                $match = new TournamentMatch(
                    $day,
                    $input->laneNumber,
                    TournamentMatchPhase::CHAMPIONSHIP,
                    false,
                );
                $match->assignSides($team1, $team2, null, null);
                $this->entityManager->persist($match);
                $this->syncPairing($match);
                $this->markInProgress($tournament);
                $this->refreshDayStatus($day);
                $this->entityManager->flush();

                return $this->views->detail($user, $tournament);
            });
        } catch (UniqueConstraintViolationException) {
            throw new TournamentRuleException('conflict', 'This confrontation could not be created. Nothing was saved.');
        }
    }

    private function findOrCreateCatchUpDay(Tournament $tournament): TournamentDay
    {
        $existing = $this->days->findCatchUpDay($tournament);
        if ($existing !== null) {
            return $existing;
        }
        $day = new TournamentDay(
            $tournament,
            1,
            TournamentDayPhase::CATCH_UP,
            $tournament->getExcludedLaneNumbers(),
        );
        $this->entityManager->persist($day);
        $this->entityManager->flush();

        return $day;
    }

    private function buildChampionshipDay(Tournament $tournament, GenerateTournamentDayRequest $input): TournamentDay
    {
        $this->assertChampionshipFormat($tournament);
        $byId = [];
        foreach ($this->teams->findForTournament($tournament) as $team) {
            $byId[(int) $team->getId()] = $team;
        }
        $absent = [];
        foreach ($input->absentTeamIds as $teamId) {
            if (!isset($byId[(int) $teamId])) {
                throw new TournamentRuleException('unknown_team', 'An absent team does not belong to this tournament.', 422);
            }
            $absent[(int) $teamId] = true;
        }
        $participating = [];
        foreach ($byId as $teamId => $team) {
            if (!isset($absent[$teamId])) {
                $participating[] = $teamId;
            }
        }
        $fakeNames = [];
        foreach ($input->fakeTeamNames as $name) {
            $trimmed = trim($name);
            if ($trimmed === '') {
                throw new TournamentRuleException('invalid_settings', 'A fictional team needs a name.', 422);
            }
            $fakeNames[] = $trimmed;
        }
        if (count($participating) + count($fakeNames) < 2) {
            throw new TournamentRuleException('not_enough_teams', 'At least two teams are required to generate a day.');
        }
        $excluded = $this->lanes->normalizeExcluded($input->excludedLaneNumbers);
        try {
            $planned = $this->planner->plan($participating, array_keys($fakeNames), $this->pairings->pairKeys($tournament));
        } catch (PairingImpossibleException) {
            throw new TournamentRuleException('no_valid_pairing', 'No valid day can be generated with the selected teams and the confrontations already planned.');
        }
        $usable = $this->lanes->usableLaneNumbers($tournament->getNumberOfLanes(), $excluded);
        if (count($usable) < count($planned)) {
            throw new TournamentRuleException('not_enough_lanes', 'There are not enough available lanes for the matches of this day.');
        }
        shuffle($usable);
        $day = new TournamentDay(
            $tournament,
            $this->days->nextNumber($tournament, TournamentDayPhase::CHAMPIONSHIP),
            TournamentDayPhase::CHAMPIONSHIP,
            $excluded,
        );
        $this->entityManager->persist($day);
        $fakeTeams = [];
        foreach ($fakeNames as $index => $fakeName) {
            $fakeTeam = new TournamentDayFakeTeam($day, $fakeName);
            $this->entityManager->persist($fakeTeam);
            $fakeTeams[$index] = $fakeTeam;
        }
        $this->entityManager->flush();
        foreach ($planned as $index => $plan) {
            $match = new TournamentMatch(
                $day,
                $usable[$index],
                TournamentMatchPhase::CHAMPIONSHIP,
                $plan->isFictional(),
            );
            $match->assignSides(
                $plan->realTeam1Id !== null ? $byId[$plan->realTeam1Id] : null,
                $plan->realTeam2Id !== null ? $byId[$plan->realTeam2Id] : null,
                $plan->fakeTeam1Index !== null ? $fakeTeams[$plan->fakeTeam1Index] : null,
                $plan->fakeTeam2Index !== null ? $fakeTeams[$plan->fakeTeam2Index] : null,
            );
            $this->entityManager->persist($match);
            $this->syncPairing($match);
            $this->occupy($match);
        }

        return $day;
    }

    private function buildPlayoffs(Tournament $tournament): void
    {
        $this->assertChampionshipFormat($tournament);
        if ($this->matches->hasPlayoffMatches($tournament)) {
            throw new TournamentRuleException('playoff_already_generated', 'The play-offs are already generated.');
        }
        if ($this->days->countChampionshipDays($tournament) < 1 || $this->days->hasOpenChampionshipDay($tournament)) {
            throw new TournamentRuleException('playoff_not_ready', 'Close every championship day before generating the play-offs.');
        }
        $qualified = [];
        foreach ($this->views->ranking($tournament)->rows as $row) {
            if ($row->qualifiedForPlayoffs) {
                $qualified[$row->position] = $row->teamId;
            }
        }
        ksort($qualified);
        $plans = $this->bracket->plan(array_values($qualified));
        $usable = $this->lanes->usableLaneNumbers($tournament->getNumberOfLanes(), $tournament->getExcludedLaneNumbers());
        $quarterMatches = count(array_filter(
            $plans,
            static fn (PlannedPlayoffMatch $plan): bool => $plan->round === TournamentPlayoffRound::QUARTER
                && $plan->byeTeamId === null
                && $plan->team1Id !== null
                && $plan->team2Id !== null,
        ));
        if (count($usable) < max(1, $quarterMatches)) {
            throw new TournamentRuleException('not_enough_lanes', 'There are not enough available lanes for the play-offs.');
        }
        $teams = [];
        foreach ($this->teams->findForTournament($tournament) as $team) {
            $teams[(int) $team->getId()] = $team;
        }
        $number = $this->days->nextNumber($tournament, TournamentDayPhase::PLAYOFF);
        $quarterDay = $this->playoffDay($tournament, $number, TournamentPlayoffRound::QUARTER);
        $semiDay = $this->playoffDay($tournament, $number + 1, TournamentPlayoffRound::SEMI);
        $finalDay = $this->playoffDay($tournament, $number + 2, TournamentPlayoffRound::FINAL);
        /** @var array<int, int> $byeAdvances */
        $byeAdvances = [];
        $quarters = $this->createRound($quarterDay, $plans, TournamentPlayoffRound::QUARTER, $usable, $teams, [], $byeAdvances);
        $this->entityManager->flush();
        $semis = $this->createRound($semiDay, $plans, TournamentPlayoffRound::SEMI, $usable, $teams, $quarters, $byeAdvances);
        $this->entityManager->flush();
        $this->createRound($finalDay, $plans, TournamentPlayoffRound::FINAL, $usable, $teams, $semis, $byeAdvances);
        $this->markInProgress($tournament);
        $this->entityManager->flush();
    }

    /**
     * @param list<\App\Service\Tournament\PlannedPlayoffMatch> $plans
     * @param array<int, TournamentTeam> $teams
     * @param array<int, TournamentMatch> $sources
     * @param array<int, int> $byeAdvances
     * @return array<int, TournamentMatch>
     */
    private function createRound(
        TournamentDay $day,
        array $plans,
        TournamentPlayoffRound $round,
        array $usable,
        array $teams,
        array $sources,
        array &$byeAdvances = [],
    ): array {
        $lanes = $usable;
        shuffle($lanes);
        $created = [];
        $laneIndex = 0;
        foreach ($plans as $plan) {
            if ($plan->round !== $round) {
                continue;
            }
            if ($plan->byeTeamId !== null) {
                $byeAdvances[$plan->slot] = $plan->byeTeamId;
                continue;
            }
            $match = new TournamentMatch($day, $lanes[$laneIndex], TournamentMatchPhase::PLAYOFF, false, $round, $plan->slot);
            ++$laneIndex;
            $team1 = $plan->team1Id !== null ? $teams[$plan->team1Id] : null;
            $team2 = $plan->team2Id !== null ? $teams[$plan->team2Id] : null;
            if ($plan->homeSourceSlot !== null || $plan->awaySourceSlot !== null) {
                $homeMatch = $plan->homeSourceSlot !== null ? ($sources[$plan->homeSourceSlot] ?? null) : null;
                $awayMatch = $plan->awaySourceSlot !== null ? ($sources[$plan->awaySourceSlot] ?? null) : null;
                $homeBye = $plan->homeSourceSlot !== null ? ($byeAdvances[$plan->homeSourceSlot] ?? null) : null;
                $awayBye = $plan->awaySourceSlot !== null ? ($byeAdvances[$plan->awaySourceSlot] ?? null) : null;
                if ($homeBye !== null) {
                    $team1 = $teams[$homeBye];
                }
                if ($awayBye !== null) {
                    $team2 = $teams[$awayBye];
                }
                $match->assignSides($team1, $team2, null, null);
                if ($homeMatch !== null || $awayMatch !== null) {
                    $match->setSources($homeMatch, $awayMatch);
                }
            } else {
                $match->assignSides($team1, $team2, null, null);
            }
            $this->entityManager->persist($match);
            $this->occupy($match);
            $created[$plan->slot] = $match;
        }

        return $created;
    }

    private function playoffDay(Tournament $tournament, int $number, TournamentPlayoffRound $round): TournamentDay
    {
        $day = new TournamentDay(
            $tournament,
            $number,
            TournamentDayPhase::PLAYOFF,
            $tournament->getExcludedLaneNumbers(),
            $round,
        );
        $this->entityManager->persist($day);

        return $day;
    }

    private function replaceChampionshipTeams(Tournament $tournament, TournamentMatch $match, int $team1Id, int $team2Id): void
    {
        if ($match->getPhase() !== TournamentMatchPhase::CHAMPIONSHIP) {
            throw new TournamentRuleException('playoff_sides_fixed', 'Play-off matches follow the bracket and cannot be edited team by team.');
        }
        if ($match->isFictional()) {
            throw new TournamentRuleException('fictional_sides_fixed', 'A fictional match keeps the teams chosen when the day was generated.');
        }
        if ($team1Id === $team2Id) {
            throw new TournamentRuleException('invalid_settings', 'A match needs two different teams.', 422);
        }
        $team1 = $this->context->requireTeam($tournament, $team1Id);
        $team2 = $this->context->requireTeam($tournament, $team2Id);
        $low = min($team1Id, $team2Id);
        $high = max($team1Id, $team2Id);
        if ($this->pairings->exists($tournament, $low, $high, (int) $match->getId())) {
            throw new TournamentRuleException('duplicate_pairing', 'These two teams are already scheduled to play in the championship.');
        }
        if ($match->getDay()->getPhase() !== TournamentDayPhase::CATCH_UP) {
            if ($this->slots->teamPlaysOnDay($match->getDay(), $team1, (int) $match->getId())
                || $this->slots->teamPlaysOnDay($match->getDay(), $team2, (int) $match->getId())) {
                throw new TournamentRuleException('team_already_playing', 'A real team cannot play two matches on the same day.');
            }
            $this->slots->deleteForMatch($match);
            $this->entityManager->flush();
        }
        $match->assignSides($team1, $team2, null, null);
        $this->syncPairing($match);
        $this->occupy($match);
    }

    /**
     * @param array<int, TournamentMatch> $dayMatches
     * @return array<int, array{team1: ?int, team2: ?int, lane: ?int}>
     */
    private function dayEdits(UpdateTournamentDayMatchesRequest $input, array $dayMatches): array
    {
        $edits = [];
        foreach ($input->matches as $item) {
            $matchId = (int) $item['matchId'];
            if (!isset($dayMatches[$matchId]) || isset($edits[$matchId])) {
                throw new TournamentRuleException('invalid_settings', 'Each match must belong to the day and appear only once.', 422);
            }
            $team1 = isset($item['team1Id']) ? (int) $item['team1Id'] : null;
            $team2 = isset($item['team2Id']) ? (int) $item['team2Id'] : null;
            if (($team1 === null) !== ($team2 === null)) {
                throw new TournamentRuleException('invalid_settings', 'Both teams of a match must be provided together.', 422);
            }
            $edits[$matchId] = [
                'team1' => $team1,
                'team2' => $team2,
                'lane' => isset($item['laneNumber']) ? (int) $item['laneNumber'] : null,
            ];
        }

        return $edits;
    }

    /**
     * @param array<int, TournamentMatch> $dayMatches
     * @param array<int, array{team1: ?int, team2: ?int, lane: ?int}> $edits
     * @return array<int, int> new lane by match id, for the matches that move
     */
    private function validatedDayLanes(Tournament $tournament, TournamentDay $day, array $dayMatches, array $edits): array
    {
        $usable = $this->lanes->usableLaneNumbers($tournament->getNumberOfLanes(), $day->getExcludedLaneNumbers());
        $moved = [];
        $taken = [];
        $duplicated = false;
        foreach ($dayMatches as $matchId => $match) {
            $lane = $edits[$matchId]['lane'] ?? $match->getLaneNumber();
            if ($lane !== $match->getLaneNumber()) {
                if (!in_array($lane, $usable, true)) {
                    throw new TournamentRuleException('lane_unavailable', 'This lane is not available for the day.', 422);
                }
                $moved[$matchId] = $lane;
            }
            $key = $match->getWave().'-'.$lane;
            $duplicated = $duplicated || isset($taken[$key]);
            $taken[$key] = true;
        }
        if ($moved !== [] && $duplicated) {
            throw new TournamentRuleException('lane_taken', 'This lane is already used by another match of the day.');
        }

        return $moved;
    }

    /**
     * @param array<int, TournamentMatch> $dayMatches
     * @param array<int, array{team1: ?int, team2: ?int, lane: ?int}> $edits
     * @param list<int> $byes final bye teams of the day
     * @return array<int, array{0: TournamentTeam, 1: TournamentTeam}> new teams by match id, for the matches that change
     */
    private function validatedDaySides(Tournament $tournament, TournamentDay $day, array $dayMatches, array $edits, array $byes): array
    {
        $roundDay = in_array($day->getPhase(), [TournamentDayPhase::SWISS, TournamentDayPhase::KNOCKOUT], true);
        $byesChanged = $byes !== $day->getByeTeamIds();
        if ($byesChanged && !$roundDay) {
            throw new TournamentRuleException('invalid_settings', 'Only swiss and knockout rounds have byes.', 422);
        }
        $changed = [];
        $final = [];
        foreach ($dayMatches as $matchId => $match) {
            $edit = $edits[$matchId] ?? null;
            $current = [$match->getTeam1()?->getId(), $match->getTeam2()?->getId()];
            if ($edit === null || $edit['team1'] === null || $edit['team2'] === null || [$edit['team1'], $edit['team2']] === $current) {
                $final[$matchId] = array_values(array_filter($current, static fn (?int $id): bool => $id !== null));
                continue;
            }
            if ($match->getPhase() !== TournamentMatchPhase::CHAMPIONSHIP) {
                if (!$roundDay || $match->hasScore() || !$this->isLatestRound($tournament, $day)) {
                    throw new TournamentRuleException('playoff_sides_fixed', 'Play-off matches follow the bracket and cannot be edited team by team.');
                }
            }
            if ($match->isFictional()) {
                throw new TournamentRuleException('fictional_sides_fixed', 'A fictional match keeps the teams chosen when the day was generated.');
            }
            if ($edit['team1'] === $edit['team2']) {
                throw new TournamentRuleException('invalid_settings', 'A match needs two different teams.', 422);
            }
            $changed[$matchId] = [
                $this->context->requireTeam($tournament, $edit['team1']),
                $this->context->requireTeam($tournament, $edit['team2']),
            ];
            $final[$matchId] = [$edit['team1'], $edit['team2']];
        }
        if ($byesChanged && !$this->isLatestRound($tournament, $day)) {
            throw new TournamentRuleException('match_locked', 'Only the latest round can be edited.');
        }
        if ($changed === [] && !$byesChanged) {
            return [];
        }
        if ($roundDay) {
            // Teams move between matches and byes: the set of teams of the round must stay the same.
            $before = [...$day->getByeTeamIds()];
            foreach ($dayMatches as $match) {
                foreach ([$match->getTeam1()?->getId(), $match->getTeam2()?->getId()] as $teamId) {
                    if ($teamId !== null) {
                        $before[] = $teamId;
                    }
                }
            }
            $after = [...$byes, ...array_merge(...array_values($final) ?: [[]])];
            sort($before);
            sort($after);
            if ($before !== $after || count($byes) !== count($day->getByeTeamIds())) {
                throw new TournamentRuleException('team_already_playing', 'A team must appear exactly once in the round, in a match or as a bye.');
            }
        } elseif ($day->getPhase() !== TournamentDayPhase::CATCH_UP) {
            $seen = [];
            foreach ($final as $teamIds) {
                foreach ($teamIds as $teamId) {
                    if (isset($seen[$teamId])) {
                        throw new TournamentRuleException('team_already_playing', 'A real team cannot play two matches on the same day.');
                    }
                    $seen[$teamId] = true;
                }
            }
        }
        $pairKeys = $this->pairings->pairKeys($tournament);
        foreach (array_keys($changed) as $matchId) {
            $low = $dayMatches[$matchId]->getChampionshipTeamLowId();
            $high = $dayMatches[$matchId]->getChampionshipTeamHighId();
            if ($low !== null && $high !== null) {
                unset($pairKeys[$low.'-'.$high]);
            }
        }
        foreach ($final as $matchId => $teamIds) {
            if (!isset($changed[$matchId]) || $dayMatches[$matchId]->getPhase() !== TournamentMatchPhase::CHAMPIONSHIP) {
                continue;
            }
            $key = min($teamIds).'-'.max($teamIds);
            if (isset($pairKeys[$key])) {
                throw new TournamentRuleException('duplicate_pairing', 'These two teams are already scheduled to play in the championship.');
            }
            $pairKeys[$key] = true;
        }

        return $changed;
    }

    private function isLatestRound(Tournament $tournament, TournamentDay $day): bool
    {
        foreach ($this->days->findForTournament($tournament) as $other) {
            if ($other->getPhase() === $day->getPhase() && $other->getNumber() > $day->getNumber()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, TournamentMatch> $dayMatches
     * @param array<int, array{0: TournamentTeam, 1: TournamentTeam}> $changed
     */
    private function applyDaySides(TournamentDay $day, array $dayMatches, array $changed): void
    {
        if ($changed === []) {
            return;
        }
        foreach (array_keys($changed) as $matchId) {
            $match = $dayMatches[$matchId];
            if ($day->getPhase() !== TournamentDayPhase::CATCH_UP) {
                $this->slots->deleteForMatch($match);
            }
            $pairing = $this->pairings->findOneByMatch($match);
            if ($pairing !== null) {
                $this->entityManager->remove($pairing);
            }
        }
        $this->entityManager->flush();
        foreach ($changed as $matchId => [$team1, $team2]) {
            $match = $dayMatches[$matchId];
            $match->assignSides($team1, $team2, null, null);
            $this->syncPairing($match);
            $this->occupy($match);
        }
    }

    private function syncPairing(TournamentMatch $match): void
    {
        $low = $match->getChampionshipTeamLowId();
        $high = $match->getChampionshipTeamHighId();
        if ($match->getId() === null) {
            if ($low !== null && $high !== null) {
                $this->entityManager->persist(new TournamentChampionshipPairing($match, $low, $high));
            }

            return;
        }
        $existing = $this->pairings->findOneByMatch($match);
        if ($low === null || $high === null) {
            if ($existing !== null) {
                $this->entityManager->remove($existing);
            }

            return;
        }
        if ($existing === null) {
            $this->entityManager->persist(new TournamentChampionshipPairing($match, $low, $high));

            return;
        }
        $existing->retarget($low, $high);
    }

    private function assertCanScore(User $user, Tournament $tournament, TournamentMatch $match): void
    {
        if ($match->getPhase() === TournamentMatchPhase::MELEE) {
            if ($this->context->viewerIsAdmin($user, $tournament)) {
                return;
            }
            throw new TournamentAccessException();
        }
        $leftReady = $match->getTeam1() !== null || $match->getFakeTeam1() !== null;
        $rightReady = $match->getTeam2() !== null || $match->getFakeTeam2() !== null;
        if (!$leftReady || !$rightReady) {
            throw new TournamentRuleException('match_not_ready', 'Both teams must be known before a score is saved.', 422);
        }
        if ($this->context->viewerIsAdmin($user, $tournament)) {
            return;
        }
        if ($match->getDay()->getStatus() === TournamentDayStatus::CLOSED) {
            throw new TournamentRuleException('day_closed', 'This day is closed. Only an administrator can change the score.', 403);
        }
        $teamId = $this->context->viewerTeamId($user, $tournament);
        $playing = array_values(array_filter([
            $match->getTeam1()?->getId(),
            $match->getTeam2()?->getId(),
        ]));
        if ($teamId === null || !in_array($teamId, $playing, true)) {
            throw new TournamentAccessException();
        }
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    private function validatedScore(TournamentMatch $match, UpdateTournamentMatchScoreRequest $input): array
    {
        if ($input->clear) {
            return [null, null];
        }
        if ($input->score1 === null || $input->score2 === null) {
            throw new TournamentRuleException('score_required', 'Both scores are required.', 422);
        }
        if ($input->score1 < 0 || $input->score1 > 13 || $input->score2 < 0 || $input->score2 > 13) {
            throw new TournamentRuleException('score_out_of_range', 'Scores must be between 0 and 13.', 422);
        }
        if ($input->score1 === $input->score2) {
            if ($match->getPhase() === TournamentMatchPhase::MELEE) {
                throw new TournamentRuleException('draws_not_allowed', 'Draws are not allowed in this tournament.', 422);
            }
            // 0-0 is a double loss, accepted wherever the bracket does not need a winner.
            if ($input->score1 === 0 && !in_array($match->getPhase(), [TournamentMatchPhase::PLAYOFF, TournamentMatchPhase::KNOCKOUT], true)) {
                return [0, 0];
            }
            if ($match->getPhase() === TournamentMatchPhase::PLAYOFF) {
                throw new TournamentRuleException('playoff_draw', 'Play-off matches cannot end in a draw.', 422);
            }
            throw new TournamentRuleException('draws_not_allowed', 'Draws are not allowed in this tournament.', 422);
        }

        return [$input->score1, $input->score2];
    }

    private function assertChampionshipFormat(Tournament $tournament): void
    {
        if ($tournament->getFormat() !== TournamentFormat::CHAMPIONSHIP_SINGLE_PLAYOFFS_8) {
            throw new TournamentRuleException('format_not_ready', 'Match generation for this format is not available yet.', 422);
        }
    }

    private function advancePlayoff(TournamentMatch $match): void
    {
        if ($match->getPhase() !== TournamentMatchPhase::PLAYOFF) {
            return;
        }
        $fed = $this->matches->findFedBy($match);
        if ($fed === null) {
            return;
        }
        $home = $fed->getHomeSourceMatch()?->getId() === $match->getId();
        $winner = $match->winnerTeam();
        $current = $home ? $fed->getTeam1() : $fed->getTeam2();
        if ($current?->getId() === $winner?->getId()) {
            return;
        }
        $this->assertDownstreamOpen($fed);
        $this->slots->deleteForMatch($fed);
        $this->entityManager->flush();
        if ($home) {
            $fed->assignSides($winner, $fed->getTeam2(), null, null);
        } else {
            $fed->assignSides($fed->getTeam1(), $winner, null, null);
        }
        $this->occupy($fed);
    }

    private function assertDownstreamOpen(TournamentMatch $match): void
    {
        if ($match->hasScore()) {
            throw new TournamentRuleException('match_locked', 'A later play-off match already has a result.');
        }
        $next = $this->matches->findFedBy($match);
        if ($next !== null) {
            $this->assertDownstreamOpen($next);
        }
    }

    private function occupy(TournamentMatch $match): void
    {
        if ($match->getDay()->getPhase() === TournamentDayPhase::CATCH_UP) {
            return;
        }
        foreach ([$match->getTeam1(), $match->getTeam2()] as $team) {
            if ($team instanceof TournamentTeam) {
                $this->entityManager->persist(new TournamentDayTeamSlot($match->getDay(), $team, $match));
            }
        }
    }

    private function assertDayDeletable(Tournament $tournament, TournamentDay $day): void
    {
        if ($day->getPhase() !== TournamentDayPhase::CHAMPIONSHIP) {
            throw new TournamentRuleException('day_not_deletable', 'Only a championship day that has not started can be removed.', 409);
        }
        if ($day->getStatus() === TournamentDayStatus::CLOSED) {
            throw new TournamentRuleException('day_already_closed', 'This day is already closed.');
        }
        if ($day->getStatus() !== TournamentDayStatus::GENERATED) {
            throw new TournamentRuleException('day_already_started', 'This day has already started and cannot be removed.', 409);
        }
        if ($this->matches->hasPlayoffMatches($tournament)) {
            throw new TournamentRuleException('playoffs_generated', 'Play-offs are generated. Championship days cannot be removed.', 409);
        }
        foreach ($this->matches->findForDay($day) as $match) {
            if ($match->hasScore()) {
                throw new TournamentRuleException('day_already_started', 'This day has already started and cannot be removed.', 409);
            }
        }
    }

    private function refreshDayStatus(TournamentDay $day): void
    {
        if ($day->getStatus() === TournamentDayStatus::CLOSED) {
            return;
        }
        $started = false;
        foreach ($this->matches->findForDay($day) as $match) {
            if (!$match->isFictional() && $match->hasScore()) {
                $started = true;
                break;
            }
        }
        $day->setStatus($started ? TournamentDayStatus::IN_PROGRESS : TournamentDayStatus::GENERATED);
    }

    private function refreshTournamentStatus(Tournament $tournament): void
    {
        if (
            $tournament->getStatus() === TournamentStatus::FINISHED
            && $tournament->getFormat() !== TournamentFormat::CHAMPIONSHIP_SINGLE_PLAYOFFS_8
        ) {
            return;
        }
        if ($this->matches->findFinal($tournament)?->hasScore() === true) {
            $tournament->setStatus(TournamentStatus::FINISHED);

            return;
        }
        if ($this->days->countForTournament($tournament) > 0) {
            $tournament->setStatus(TournamentStatus::IN_PROGRESS);

            return;
        }
        $tournament->setStatus(TournamentStatus::UPCOMING);
    }

    private function markInProgress(Tournament $tournament): void
    {
        if ($tournament->getStatus() === TournamentStatus::UPCOMING) {
            $tournament->setStatus(TournamentStatus::IN_PROGRESS);
        }
    }
}
