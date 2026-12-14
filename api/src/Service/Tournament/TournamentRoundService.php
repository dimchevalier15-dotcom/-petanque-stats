<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Dto\Response\TournamentDetailResponse;
use App\Entity\Tournament;
use App\Entity\TournamentDay;
use App\Entity\TournamentMatch;
use App\Entity\TournamentTeam;
use App\Entity\User;
use App\Enum\TournamentDayPhase;
use App\Enum\TournamentFormat;
use App\Enum\TournamentMatchPhase;
use App\Enum\TournamentPlayoffRound;
use App\Enum\TournamentStatus;
use App\Repository\TournamentDayRepository;
use App\Repository\TournamentMatchRepository;
use App\Repository\TournamentRepository;
use App\Repository\TournamentTeamRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final class TournamentRoundService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TournamentContext $context,
        private TournamentViewFactory $views,
        private TournamentRepository $tournaments,
        private TournamentTeamRepository $teams,
        private TournamentDayRepository $days,
        private TournamentMatchRepository $matches,
        private TournamentLaneCatalog $lanes,
        private SwissPairing $swissPairing,
        private SwissStanding $swissStanding,
        private KnockoutDraw $knockoutDraw,
        private PlayoffSeeding $playoffSeeding,
        private FullRankingRound $fullRanking,
        private MastersGroups $masters,
        private TournamentRoundCompletion $completion,
        private SlovakMastersSchedule $slovak,
        private SuperMeleeSchedule $melee,
    ) {
    }

    public function finish(User $user, int $tournamentId): TournamentDetailResponse
    {
        $tournament = $this->context->requireAdmin($user, $tournamentId);
        if ($tournament->getStatus() === TournamentStatus::FINISHED) {
            return $this->views->detail($user, $tournament);
        }
        if (!$this->completion->isExhausted($tournament)) {
            throw new TournamentRuleException('tournament_not_complete', 'The next round can still be generated.', 422);
        }
        $tournament->setStatus(TournamentStatus::FINISHED);
        $this->entityManager->flush();

        return $this->views->detail($user, $tournament);
    }

    public function generateNext(User $user, int $tournamentId): TournamentDetailResponse
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($user, $tournamentId): TournamentDetailResponse {
                $tournament = $this->context->requireAdmin($user, $tournamentId);
                $this->tournaments->lockById((int) $tournament->getId());
                if ($tournament->getFormat() === TournamentFormat::SUPER_MELEE) {
                    $this->melee->generate($tournament);
                    if ($tournament->getStatus() === TournamentStatus::UPCOMING) {
                        $tournament->setStatus(TournamentStatus::IN_PROGRESS);
                    }
                    $this->entityManager->flush();

                    return $this->views->detail($user, $tournament);
                }
                $teams = $this->realTeams($tournament);
                if (count($teams) < 2) {
                    throw new TournamentRuleException('not_enough_teams', 'At least two teams are required.', 422);
                }
                match ($tournament->getFormat()) {
                    TournamentFormat::SWISS_PLAYOFFS, TournamentFormat::IBA_SWISS => $this->generateSwiss($tournament, $teams),
                    TournamentFormat::KNOCKOUT => $this->generateKnockout($tournament, $teams),
                    TournamentFormat::KNOCKOUT_FULL_RANKING => $this->generateFullRanking($tournament, $teams),
                    TournamentFormat::MASTERS => $this->generateMasters($tournament, $teams),
                    TournamentFormat::SLOVAK_MASTERS => $this->slovak->generate($tournament, $teams),
                    TournamentFormat::CHAMPIONSHIP_SINGLE_PLAYOFFS_8 => throw new TournamentRuleException('format_not_ready', 'This format keeps its championship day generation.', 422),
                    TournamentFormat::SUPER_MELEE => throw new TournamentRuleException('format_not_ready', 'Super Mêlée uses its own round generation.', 422),
                };
                if ($tournament->getStatus() === TournamentStatus::UPCOMING) {
                    $tournament->setStatus(TournamentStatus::IN_PROGRESS);
                }
                $this->entityManager->flush();

                return $this->views->detail($user, $tournament);
            });
        } catch (UniqueConstraintViolationException) {
            throw new TournamentRuleException('conflict', 'This round duplicates matches that are already planned. Nothing was saved.', 409);
        } catch (PairingImpossibleException) {
            throw new TournamentRuleException('pairing_impossible', 'No pairing avoids a rematch. Nothing was generated.', 422);
        }
    }

    /**
     * @param array<int, TournamentTeam> $teams
     */
    private function generateSwiss(Tournament $tournament, array $teams): void
    {
        $rounds = $tournament->getSwissRounds();
        if ($rounds === null || $rounds < 1) {
            throw new TournamentRuleException('format_not_ready', 'The number of Swiss rounds is missing.', 422);
        }
        $swissDays = $this->daysFor($tournament, TournamentDayPhase::SWISS);
        foreach ($swissDays as $day) {
            if ($this->winnersInSlotOrder($this->matches->findForDay($day)) === null) {
                throw new TournamentRuleException('round_not_ready', 'Score every match of the current round before generating the next one.', 422);
            }
        }
        if (count($swissDays) >= $rounds) {
            if ($tournament->getFormat() === TournamentFormat::IBA_SWISS) {
                throw new TournamentRuleException('tournament_complete', 'Every Swiss round is already generated.', 422);
            }
            $this->generateSwissPlayoff($tournament, $teams, $swissDays);

            return;
        }
        [$wins, $byeCounts, $blocked] = $this->swissState($swissDays);
        $order = array_keys($teams);
        shuffle($order);
        $plan = $this->swissPairing->plan(array_keys($teams), $wins, $byeCounts, $blocked, $order);
        $this->persistRound(
            $tournament,
            $teams,
            TournamentDayPhase::SWISS,
            TournamentMatchPhase::SWISS,
            count($swissDays) + 1,
            $plan->pairs,
            $plan->byeTeamId === null ? [] : [$plan->byeTeamId],
            [],
            $order,
            null,
            null,
            null,
            null,
        );
    }

    /**
     * @param array<int, TournamentTeam> $teams
     * @param list<TournamentDay> $swissDays
     */
    private function generateSwissPlayoff(Tournament $tournament, array $teams, array $swissDays): void
    {
        $playoffDays = $this->daysFor($tournament, TournamentDayPhase::PLAYOFF);
        if ($playoffDays === []) {
            $qualifiers = $tournament->getPlayoffQualifiers();
            if ($qualifiers === null || !in_array($qualifiers, [2, 4, 8, 16, 32], true)) {
                throw new TournamentRuleException('format_not_ready', 'The number of qualified teams is missing.', 422);
            }
            if ($qualifiers > count($teams)) {
                throw new TournamentRuleException('not_enough_teams', 'There are fewer teams than playoff places.', 422);
            }
            $rows = $this->swissRows($teams, $swissDays);
            if ($this->swissStanding->cutoffTied($rows, $qualifiers)) {
                throw new TournamentRuleException('tie_unresolved', 'The last playoff place is tied. Nothing was generated.', 422);
            }
            $ranked = [];
            foreach (array_slice($rows, 0, $qualifiers) as $row) {
                $ranked[] = $row['teamId'];
            }
            $pairs = $this->playoffSeeding->pairs($ranked);
            $this->persistRound(
                $tournament,
                $teams,
                TournamentDayPhase::PLAYOFF,
                TournamentMatchPhase::PLAYOFF,
                1,
                $pairs,
                [],
                [],
                $ranked,
                'playoff-1',
                null,
                null,
                $this->playoffSeeding->roundName(count($pairs)),
            );

            return;
        }
        $last = $playoffDays[array_key_last($playoffDays)];
        $winners = $this->winnersInSlotOrder($this->matches->findForDay($last));
        if ($winners === null) {
            throw new TournamentRuleException('round_not_ready', 'Score every playoff match before generating the next round.', 422);
        }
        if (count($winners) < 2) {
            throw new TournamentRuleException('tournament_complete', 'The playoff bracket is complete.', 422);
        }
        $pairs = [];
        for ($index = 0; $index < count($winners); $index += 2) {
            $pairs[] = [$winners[$index], $winners[$index + 1]];
        }
        $number = count($playoffDays) + 1;
        $this->persistRound(
            $tournament,
            $teams,
            TournamentDayPhase::PLAYOFF,
            TournamentMatchPhase::PLAYOFF,
            $number,
            $pairs,
            [],
            [],
            $winners,
            'playoff-'.$number,
            null,
            null,
            $this->playoffSeeding->roundName(count($pairs)),
        );
    }

    /**
     * @param array<int, TournamentTeam> $teams
     */
    private function generateMasters(Tournament $tournament, array $teams): void
    {
        $groupDays = $this->daysFor($tournament, TournamentDayPhase::GROUP);
        $step = count($groupDays);
        if ($step === 0) {
            if (!$this->masters->acceptsTeamCount(count($teams))) {
                throw new TournamentRuleException('masters_team_count', 'Masters needs a multiple of 4 teams, at least 4.', 422);
            }
            $order = array_keys($teams);
            shuffle($order);
            $this->persistRound(
                $tournament,
                $teams,
                TournamentDayPhase::GROUP,
                TournamentMatchPhase::KNOCKOUT,
                1,
                $this->masters->openingPairs($order),
                [],
                [],
                $order,
                'masters-open',
                null,
                null,
                null,
            );

            return;
        }
        if ($step === 1) {
            $opening = $this->outcomesInSlotOrder($this->matches->findForDay($groupDays[0]));
            if ($opening === null) {
                throw new TournamentRuleException('round_not_ready', 'Score every match of the current round before generating the next one.', 422);
            }
            $this->persistRound(
                $tournament,
                $teams,
                TournamentDayPhase::GROUP,
                TournamentMatchPhase::KNOCKOUT,
                2,
                $this->masters->crossPairs($opening),
                [],
                [],
                $groupDays[0]->getDrawOrder() ?? [],
                'masters-cross',
                null,
                null,
                null,
            );

            return;
        }
        if ($step === 2) {
            $cross = $this->outcomesInSlotOrder($this->matches->findForDay($groupDays[1]));
            if ($cross === null) {
                throw new TournamentRuleException('round_not_ready', 'Score every match of the current round before generating the next one.', 422);
            }
            $this->persistRound(
                $tournament,
                $teams,
                TournamentDayPhase::GROUP,
                TournamentMatchPhase::KNOCKOUT,
                3,
                $this->masters->barragePairs($cross),
                [],
                [],
                $groupDays[1]->getDrawOrder() ?? [],
                'masters-barrage',
                null,
                null,
                null,
            );

            return;
        }

        $knockoutDays = $this->daysFor($tournament, TournamentDayPhase::KNOCKOUT);
        if ($knockoutDays === []) {
            $cross = $this->outcomesInSlotOrder($this->matches->findForDay($groupDays[1]));
            $barrages = $this->outcomesInSlotOrder($this->matches->findForDay($groupDays[2]));
            if ($cross === null || $barrages === null) {
                throw new TournamentRuleException('round_not_ready', 'Score every barrage before generating the knockout.', 422);
            }
            $qualified = $this->masters->qualifiers($cross, $barrages);
            $barragistes = $qualified['barragistes'];
            shuffle($barragistes);
            $this->persistRound(
                $tournament,
                $teams,
                TournamentDayPhase::KNOCKOUT,
                TournamentMatchPhase::KNOCKOUT,
                1,
                $this->masters->firstKnockoutPairs($qualified['seeds'], $barragistes),
                [],
                [],
                [...$qualified['seeds'], ...$barragistes],
                'ko-1',
                null,
                null,
                $this->knockoutRoundName(count($qualified['seeds']), 0),
            );

            return;
        }

        $last = $knockoutDays[array_key_last($knockoutDays)];
        $winners = $this->winnersInSlotOrder($this->matches->findForDay($last));
        if ($winners === null) {
            throw new TournamentRuleException('round_not_ready', 'Score every match of the current round before generating the next one.', 422);
        }
        $advancers = $this->knockoutDraw->advancers($winners, $last->getByeTeamIds());
        if (count($advancers) < 2) {
            throw new TournamentRuleException('tournament_complete', 'The knockout bracket is complete.', 422);
        }
        shuffle($advancers);
        $next = $this->knockoutDraw->firstRound($advancers);
        $number = count($knockoutDays) + 1;
        $this->persistRound(
            $tournament,
            $teams,
            TournamentDayPhase::KNOCKOUT,
            TournamentMatchPhase::KNOCKOUT,
            $number,
            $next['pairs'],
            $next['byes'],
            [],
            $advancers,
            'ko-'.$number,
            null,
            null,
            $this->knockoutRoundName(count($next['pairs']), count($next['byes'])),
        );
    }

    /**
     * @param array<int, TournamentTeam> $teams
     */
    private function generateKnockout(Tournament $tournament, array $teams): void
    {
        $knockoutDays = $this->daysFor($tournament, TournamentDayPhase::KNOCKOUT);
        if ($knockoutDays === []) {
            $order = array_keys($teams);
            shuffle($order);
            $first = $this->knockoutDraw->firstRound($order);
            $this->persistRound(
                $tournament,
                $teams,
                TournamentDayPhase::KNOCKOUT,
                TournamentMatchPhase::KNOCKOUT,
                1,
                $first['pairs'],
                $first['byes'],
                [],
                $order,
                'ko-1',
                null,
                null,
                $this->knockoutRoundName(count($first['pairs']), count($first['byes'])),
            );

            return;
        }
        $last = $knockoutDays[array_key_last($knockoutDays)];
        $winners = $this->winnersInSlotOrder($this->matches->findForDay($last));
        if ($winners === null) {
            throw new TournamentRuleException('round_not_ready', 'Score every match of the current round before generating the next one.', 422);
        }
        $advancers = $this->knockoutDraw->advancers($winners, $last->getByeTeamIds());
        if (count($advancers) < 2) {
            throw new TournamentRuleException('tournament_complete', 'The knockout bracket is complete.', 422);
        }
        $next = $this->knockoutDraw->firstRound($advancers);
        $number = count($knockoutDays) + 1;
        $this->persistRound(
            $tournament,
            $teams,
            TournamentDayPhase::KNOCKOUT,
            TournamentMatchPhase::KNOCKOUT,
            $number,
            $next['pairs'],
            $next['byes'],
            [],
            $advancers,
            'ko-'.$number,
            null,
            null,
            $this->knockoutRoundName(count($next['pairs']), count($next['byes'])),
        );
    }

    private function knockoutRoundName(int $pairCount, int $byeCount): ?TournamentPlayoffRound
    {
        if ($pairCount === 1 && $byeCount === 0) {
            return TournamentPlayoffRound::FINAL;
        }

        return null;
    }

    /**
     * @param array<int, TournamentTeam> $teams
     */
    private function generateFullRanking(Tournament $tournament, array $teams): void
    {
        $days = [];
        foreach ($this->daysFor($tournament, TournamentDayPhase::KNOCKOUT) as $day) {
            $key = $day->getBracketKey();
            if ($key !== null) {
                $days[$key] = $day;
            }
        }
        $root = isset($days['R']) ? $days['R']->getDrawOrder() : $this->shuffled(array_keys($teams));
        $created = 0;
        $nextNumber = $this->days->nextNumber($tournament, TournamentDayPhase::KNOCKOUT);
        $this->materializeBranch($tournament, $teams, $days, 'R', $root, 1, $created, $nextNumber);
        if ($created > 0) {
            return;
        }
        if ($this->fullRankingComplete($days, 'R', $root, 1)) {
            throw new TournamentRuleException('tournament_complete', 'Every ranking place is already decided.', 422);
        }
        throw new TournamentRuleException('round_not_ready', 'Score the current matches before generating the next round.', 422);
    }

    /**
     * @param array<int, TournamentTeam> $teams
     * @param array<string, TournamentDay> $days
     * @param list<int> $teamIds
     */
    private function materializeBranch(Tournament $tournament, array $teams, array &$days, string $key, array $teamIds, int $rankFrom, int &$created, int &$nextNumber): void
    {
        if (count($teamIds) < 2) {
            return;
        }
        $day = $days[$key] ?? null;
        if (!$day instanceof TournamentDay) {
            $shape = $this->fullRanking->describe(count($teamIds));
            $pairs = [];
            for ($index = 0; $index < $shape['playing']; $index += 2) {
                $pairs[] = [$teamIds[$index], $teamIds[$index + 1]];
            }
            $days[$key] = $this->persistRound(
                $tournament,
                $teams,
                TournamentDayPhase::KNOCKOUT,
                TournamentMatchPhase::KNOCKOUT,
                $nextNumber,
                $pairs,
                [],
                array_values(array_slice($teamIds, $shape['playing'])),
                $teamIds,
                $key,
                $rankFrom,
                $rankFrom + count($teamIds) - 1,
                null,
            );
            ++$created;
            ++$nextNumber;

            return;
        }
        $winners = $this->winnersInSlotOrder($this->matches->findForDay($day));
        if ($winners === null) {
            return;
        }
        $split = $this->fullRanking->split($day->getDrawOrder(), $winners, $day->getRankFrom() ?? $rankFrom);
        $this->materializeBranch($tournament, $teams, $days, $key.'/W', $split['upper'], $split['upperFrom'], $created, $nextNumber);
        $this->materializeBranch($tournament, $teams, $days, $key.'/L', $split['lower'], $split['lowerFrom'], $created, $nextNumber);
    }

    /**
     * @param array<string, TournamentDay> $days
     * @param list<int> $teamIds
     */
    private function fullRankingComplete(array $days, string $key, array $teamIds, int $rankFrom): bool
    {
        if (count($teamIds) < 2) {
            return true;
        }
        $day = $days[$key] ?? null;
        if (!$day instanceof TournamentDay) {
            return false;
        }
        $winners = $this->winnersInSlotOrder($this->matches->findForDay($day));
        if ($winners === null) {
            return false;
        }
        $split = $this->fullRanking->split($day->getDrawOrder(), $winners, $day->getRankFrom() ?? $rankFrom);

        return $this->fullRankingComplete($days, $key.'/W', $split['upper'], $split['upperFrom'])
            && $this->fullRankingComplete($days, $key.'/L', $split['lower'], $split['lowerFrom']);
    }

    /**
     * @param list<TournamentDay> $swissDays
     * @return array{0: array<int, int>, 1: array<int, int>, 2: array<string, true>}
     */
    private function swissState(array $swissDays): array
    {
        $wins = [];
        $byeCounts = [];
        $blocked = [];
        foreach ($swissDays as $day) {
            foreach ($day->getByeTeamIds() as $teamId) {
                $wins[$teamId] = ($wins[$teamId] ?? 0) + 1;
                $byeCounts[$teamId] = ($byeCounts[$teamId] ?? 0) + 1;
            }
            foreach ($this->matches->findForDay($day) as $match) {
                $team1 = $match->getTeam1();
                $team2 = $match->getTeam2();
                if ($team1 === null || $team2 === null) {
                    continue;
                }
                $blocked[TournamentPairKey::of((int) $team1->getId(), (int) $team2->getId())] = true;
                $winner = $match->winnerTeam();
                if ($winner !== null) {
                    $winnerId = (int) $winner->getId();
                    $wins[$winnerId] = ($wins[$winnerId] ?? 0) + 1;
                }
            }
        }

        return [$wins, $byeCounts, $blocked];
    }

    /**
     * @param array<int, TournamentTeam> $teams
     * @param list<TournamentDay> $swissDays
     * @return list<array{teamId: int, wins: int, played: int, losses: int}>
     */
    private function swissRows(array $teams, array $swissDays): array
    {
        $matches = [];
        $byes = [];
        foreach ($swissDays as $day) {
            foreach ($day->getByeTeamIds() as $teamId) {
                $byes[] = $teamId;
            }
            foreach ($this->matches->findForDay($day) as $match) {
                if (!$match->hasScore() || $match->getTeam1() === null || $match->getTeam2() === null) {
                    continue;
                }
                $matches[] = [
                    (int) $match->getTeam1()->getId(),
                    (int) $match->getTeam2()->getId(),
                    (int) $match->getScore1(),
                    (int) $match->getScore2(),
                ];
            }
        }

        return $this->swissStanding->rank(array_keys($teams), $matches, $byes);
    }

    /**
     * @param list<TournamentMatch> $matches
     * @return list<array{winner: int, loser: int}>|null
     */
    private function outcomesInSlotOrder(array $matches): ?array
    {
        usort($matches, static fn (TournamentMatch $left, TournamentMatch $right): int => ($left->getPlayoffSlot() ?? 0) <=> ($right->getPlayoffSlot() ?? 0));
        $outcomes = [];
        foreach ($matches as $match) {
            $winner = $match->winnerTeam();
            $team1 = $match->getTeam1();
            $team2 = $match->getTeam2();
            if ($winner === null || $team1 === null || $team2 === null) {
                return null;
            }
            $loser = $winner->getId() === $team1->getId() ? $team2 : $team1;
            $outcomes[] = ['winner' => (int) $winner->getId(), 'loser' => (int) $loser->getId()];
        }

        return $outcomes;
    }

    /**
     * @param list<TournamentMatch> $matches
     * @return list<int>|null
     */
    private function winnersInSlotOrder(array $matches): ?array
    {
        usort($matches, static fn (TournamentMatch $left, TournamentMatch $right): int => ($left->getPlayoffSlot() ?? 0) <=> ($right->getPlayoffSlot() ?? 0));
        $winners = [];
        foreach ($matches as $match) {
            $winner = $match->winnerTeam();
            if ($winner === null) {
                return null;
            }
            $winners[] = (int) $winner->getId();
        }

        return $winners;
    }

    /**
     * @param array<int, TournamentTeam> $teams
     * @param list<array{0: int, 1: int}> $pairs
     * @param list<int> $byeTeamIds
     * @param list<int> $exemptTeamIds
     * @param list<int> $drawOrder
     */
    private function persistRound(
        Tournament $tournament,
        array $teams,
        TournamentDayPhase $dayPhase,
        TournamentMatchPhase $matchPhase,
        int $number,
        array $pairs,
        array $byeTeamIds,
        array $exemptTeamIds,
        array $drawOrder,
        ?string $bracketKey,
        ?int $rankFrom,
        ?int $rankTo,
        ?TournamentPlayoffRound $round,
    ): TournamentDay {
        if ($pairs === []) {
            throw new TournamentRuleException('not_enough_teams', 'This round has no match to generate.', 422);
        }
        $usable = $this->lanes->usableLaneNumbers($tournament->getNumberOfLanes(), $tournament->getExcludedLaneNumbers());
        if ($usable === []) {
            throw new TournamentRuleException('not_enough_lanes', 'There is no available lane.', 422);
        }
        $day = new TournamentDay($tournament, $number, $dayPhase, $tournament->getExcludedLaneNumbers(), $round);
        $day->configureRound($byeTeamIds, $exemptTeamIds, $drawOrder, $bracketKey, $rankFrom, $rankTo);
        $this->entityManager->persist($day);
        $laneCount = count($usable);
        foreach ($pairs as $index => [$homeId, $awayId]) {
            if ($homeId === $awayId || !isset($teams[$homeId], $teams[$awayId])) {
                throw new TournamentRuleException('invalid_settings', 'A match needs two different teams.', 422);
            }
            $match = new TournamentMatch($day, $usable[$index % $laneCount], $matchPhase, false, $round, $index + 1);
            $match->setWave(intdiv($index, $laneCount) + 1);
            $match->assignSides($teams[$homeId], $teams[$awayId], null, null);
            $this->entityManager->persist($match);
        }

        return $day;
    }

    /**
     * @return array<int, TournamentTeam>
     */
    private function realTeams(Tournament $tournament): array
    {
        $teams = [];
        foreach ($this->teams->findForTournament($tournament) as $team) {
            $teams[(int) $team->getId()] = $team;
        }

        return $teams;
    }

    /**
     * @return list<TournamentDay>
     */
    private function daysFor(Tournament $tournament, TournamentDayPhase $phase): array
    {
        $days = [];
        foreach ($this->days->findForTournament($tournament) as $day) {
            if ($day->getPhase() === $phase) {
                $days[] = $day;
            }
        }
        usort($days, static fn (TournamentDay $left, TournamentDay $right): int => $left->getNumber() <=> $right->getNumber());

        return $days;
    }

    /**
     * @param list<int> $teamIds
     * @return list<int>
     */
    private function shuffled(array $teamIds): array
    {
        shuffle($teamIds);

        return $teamIds;
    }
}
