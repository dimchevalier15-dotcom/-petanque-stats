<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Entity\TournamentDay;
use App\Entity\TournamentMatch;
use App\Entity\TournamentStage;
use App\Entity\TournamentTeam;
use App\Enum\TournamentDayPhase;
use App\Enum\TournamentMatchPhase;
use App\Enum\TournamentPlayoffRound;
use App\Repository\TournamentDayRepository;
use App\Repository\TournamentMatchRepository;
use App\Repository\TournamentTeamRepository;
use App\Service\Tournament\TournamentLaneCatalog;
use App\Service\Tournament\TournamentRuleException;
use Doctrine\ORM\EntityManagerInterface;

final class StageRoundWriter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TournamentDayRepository $days,
        private TournamentMatchRepository $matches,
        private TournamentTeamRepository $teams,
        private TournamentLaneCatalog $lanes,
    ) {
    }

    /**
     * @return array<int, TournamentTeam>
     */
    public function teamsById(TournamentStage $stage): array
    {
        $teams = [];
        foreach ($this->teams->findForTournament($stage->getTournament()) as $team) {
            $teams[(int) $team->getId()] = $team;
        }

        return $teams;
    }

    /**
     * @return list<TournamentDay>
     */
    public function days(TournamentStage $stage): array
    {
        $days = [];
        foreach ($this->days->findForTournament($stage->getTournament()) as $day) {
            if ($day->getStage()->getId() === $stage->getId()) {
                $days[] = $day;
            }
        }
        usort($days, static fn (TournamentDay $left, TournamentDay $right): int => $left->getNumber() <=> $right->getNumber());

        return $days;
    }

    /**
     * @param array<int, TournamentTeam> $teams
     * @param list<array{0: int, 1: int}> $pairs
     * @param list<int> $byeTeamIds
     * @param list<int> $exemptTeamIds
     * @param list<int> $drawOrder
     */
    public function persist(
        TournamentStage $stage,
        array $teams,
        int $number,
        array $pairs,
        array $byeTeamIds = [],
        array $exemptTeamIds = [],
        array $drawOrder = [],
        ?string $bracketKey = null,
        ?int $rankFrom = null,
        ?int $rankTo = null,
        ?TournamentPlayoffRound $round = null,
    ): TournamentDay {
        if ($pairs === []) {
            throw new TournamentRuleException('not_enough_teams', 'This round has no match to generate.', 422);
        }
        $tournament = $stage->getTournament();
        $usable = $this->lanes->usableLaneNumbers($tournament->getNumberOfLanes(), $tournament->getExcludedLaneNumbers());
        if ($usable === []) {
            throw new TournamentRuleException('not_enough_lanes', 'There is no available lane.', 422);
        }
        $day = new TournamentDay(
            $stage,
            $number,
            TournamentDayPhase::fromSystem($stage->getSystem()),
            $tournament->getExcludedLaneNumbers(),
            $round,
        );
        $day->configureRound($byeTeamIds, $exemptTeamIds, $drawOrder, $bracketKey, $rankFrom, $rankTo);
        $this->entityManager->persist($day);
        $laneCount = count($usable);
        $matchPhase = TournamentMatchPhase::fromSystem($stage->getSystem());
        foreach ($pairs as $index => [$homeId, $awayId]) {
            if ($homeId === $awayId || !isset($teams[$homeId], $teams[$awayId])) {
                throw new TournamentRuleException('invalid_settings', 'A match needs two different teams.', 422);
            }
            $match = new TournamentMatch($day, $usable[$index % $laneCount], $matchPhase, false, $round, $index + 1);
            $match->setWave(intdiv($index, $laneCount) + 1);
            $match->assignSides($teams[$homeId], $teams[$awayId], null, null);
            $this->entityManager->persist($match);
        }
        // Callers read the new day back through queries, which need its identifier.
        $this->entityManager->flush();

        return $day;
    }

    /**
     * @param array<int, TournamentTeam> $teams
     */
    public function appendMatch(
        TournamentDay $day,
        array $teams,
        int $homeId,
        int $awayId,
        TournamentPlayoffRound $round,
        int $slot,
    ): void {
        if ($homeId === $awayId || !isset($teams[$homeId], $teams[$awayId])) {
            throw new TournamentRuleException('invalid_settings', 'A match needs two different teams.', 422);
        }
        $tournament = $day->getTournament();
        $usable = $this->lanes->usableLaneNumbers($tournament->getNumberOfLanes(), $tournament->getExcludedLaneNumbers());
        if ($usable === []) {
            throw new TournamentRuleException('not_enough_lanes', 'There is no available lane.', 422);
        }
        $wave = 1;
        foreach ($this->matches->findForDay($day) as $existing) {
            $wave = max($wave, $existing->getWave() + 1);
        }
        $match = new TournamentMatch(
            $day,
            $usable[0],
            TournamentMatchPhase::fromSystem($day->getStage()->getSystem()),
            false,
            $round,
            $slot,
        );
        $match->setWave($wave);
        $match->assignSides($teams[$homeId], $teams[$awayId], null, null);
        $this->entityManager->persist($match);
    }

    public function dayIsScored(TournamentDay $day): bool
    {
        $matches = $this->matches->findForDay($day);
        if ($matches === []) {
            return false;
        }
        foreach ($matches as $match) {
            if (!$match->isFinished()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<TournamentMatch>
     */
    public function orderedMatches(TournamentDay $day): array
    {
        $matches = $this->matches->findForDay($day);
        usort($matches, static fn (TournamentMatch $left, TournamentMatch $right): int => ($left->getPlayoffSlot() ?? 0) <=> ($right->getPlayoffSlot() ?? 0));

        return $matches;
    }

    /**
     * @return list<int>|null
     */
    public function winners(TournamentDay $day): ?array
    {
        $winners = [];
        foreach ($this->orderedMatches($day) as $match) {
            $winner = $match->winnerTeam();
            if ($winner === null) {
                return null;
            }
            $winners[] = (int) $winner->getId();
        }

        return $winners;
    }

    /**
     * @return list<array{winner: int, loser: int}>|null
     */
    public function outcomes(TournamentDay $day): ?array
    {
        $outcomes = [];
        foreach ($this->orderedMatches($day) as $match) {
            $winner = $match->winnerTeam();
            $home = $match->getTeam1();
            $away = $match->getTeam2();
            if ($winner === null || $home === null || $away === null) {
                return null;
            }
            $loser = $winner->getId() === $home->getId() ? $away : $home;
            $outcomes[] = ['winner' => (int) $winner->getId(), 'loser' => (int) $loser->getId()];
        }

        return $outcomes;
    }

    public function assertCurrentRoundScored(TournamentStage $stage): void
    {
        foreach ($this->days($stage) as $day) {
            if (!$this->dayIsScored($day)) {
                throw new TournamentRuleException('round_not_ready', 'Score every match of the current round before generating the next one.', 422);
            }
        }
    }
}
