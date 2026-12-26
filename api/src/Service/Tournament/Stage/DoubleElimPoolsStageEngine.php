<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Dto\Response\TournamentRankingResponse;
use App\Entity\TournamentStage;
use App\Enum\TournamentSystem;
use App\Service\Tournament\MastersGroupRanking;
use App\Service\Tournament\MastersGroups;
use App\Service\Tournament\TournamentRuleException;

final class DoubleElimPoolsStageEngine implements StageEngine
{
    public function __construct(
        private StageRoster $roster,
        private StageRoundWriter $writer,
        private StageRankingFactory $rankingFactory,
        private MastersGroups $masters,
        private MastersGroupRanking $groupRanking,
    ) {
    }

    public function supports(TournamentSystem $system): bool
    {
        return $system === TournamentSystem::DOUBLE_ELIM_POOLS;
    }

    public function start(TournamentStage $stage): void
    {
        $this->generateNext($stage);
    }

    public function generateNext(TournamentStage $stage): void
    {
        $days = $this->writer->days($stage);
        $step = count($days);
        $teams = $this->roster->teams($stage);
        if ($step === 0) {
            $pairs = [];
            $order = [];
            foreach ($this->roster->idsByGroup($stage) as $teamIds) {
                $pairs = [...$pairs, ...$this->masters->openingPairs($teamIds)];
                $order = [...$order, ...$teamIds];
            }
            $this->writer->persist($stage, $teams, 1, $pairs, [], [], $order, 'pools-open');

            return;
        }
        $this->writer->assertCurrentRoundScored($stage);
        if ($step === 1) {
            $opening = $this->groupOutcomes($stage, 0);
            $pairs = [];
            foreach ($opening as $outcomes) {
                $pairs = [...$pairs, ...$this->masters->crossPairs($outcomes)];
            }
            $this->writer->persist($stage, $teams, 2, $pairs, [], [], $days[0]->getDrawOrder(), 'pools-cross');

            return;
        }
        if ($step === 2) {
            $cross = $this->groupOutcomes($stage, 1);
            $pairs = [];
            foreach ($cross as $outcomes) {
                $pairs = [...$pairs, ...$this->masters->barragePairs($outcomes)];
            }
            $this->writer->persist($stage, $teams, 3, $pairs, [], [], $days[1]->getDrawOrder(), 'pools-barrage');

            return;
        }
        throw new TournamentRuleException('tournament_complete', 'Every pool match is already generated.', 422);
    }

    public function isComplete(TournamentStage $stage): bool
    {
        $days = $this->writer->days($stage);
        if (count($days) < 3) {
            return false;
        }
        foreach ($days as $day) {
            if (!$this->writer->dayIsScored($day)) {
                return false;
            }
        }

        return true;
    }

    public function ranking(TournamentStage $stage): TournamentRankingResponse
    {
        $groups = [];
        $flat = [];
        $qualifiers = $stage->intSetting('qualifiersPerGroup', 2);
        foreach ($this->groupRows($stage) as $groupNumber => $rows) {
            $mapped = [];
            foreach ($rows as $index => $row) {
                $item = [
                    'teamId' => $row['teamId'],
                    'wins' => $row['wins'],
                    'losses' => $row['losses'],
                    'played' => $row['played'],
                    'pointsFor' => $row['pointsFor'],
                    'pointsAgainst' => $row['pointsAgainst'],
                    'qualified' => $index < $qualifiers,
                ];
                $mapped[] = $item;
                $flat[] = $item;
            }
            $groups[] = ['number' => $groupNumber, 'rows' => $mapped];
        }

        return $this->rankingFactory->build($stage, $flat, false, $groups);
    }

    public function qualified(TournamentStage $stage): array
    {
        $qualifiers = $stage->intSetting('qualifiersPerGroup', 2);
        $qualified = [];
        $seed = 1;
        $byPlace = [];
        foreach ($this->groupRows($stage) as $groupNumber => $rows) {
            foreach (array_slice($rows, 0, min($qualifiers, count($rows))) as $place => $row) {
                $byPlace[$place][] = ['teamId' => $row['teamId'], 'groupNumber' => $groupNumber];
            }
        }
        ksort($byPlace);
        foreach ($byPlace as $placeRows) {
            foreach ($placeRows as $row) {
                $qualified[] = ['teamId' => $row['teamId'], 'seedRank' => $seed, 'groupNumber' => $row['groupNumber']];
                ++$seed;
            }
        }

        return $qualified;
    }

    /**
     * @return list<list<array{winner: int, loser: int}>>
     */
    private function groupOutcomes(TournamentStage $stage, int $dayIndex): array
    {
        $day = $this->writer->days($stage)[$dayIndex];
        $outcomes = $this->writer->outcomes($day);
        if ($outcomes === null) {
            throw new TournamentRuleException('round_not_ready', 'Score every match of the current round before generating the next one.', 422);
        }
        $byGroup = [];
        foreach ($this->roster->idsByGroup($stage) as $groupNumber => $teamIds) {
            $byGroup[$groupNumber] = [];
            foreach ($outcomes as $outcome) {
                if (in_array($outcome['winner'], $teamIds, true)) {
                    $byGroup[$groupNumber][] = $outcome;
                }
            }
        }

        return array_values($byGroup);
    }

    /**
     * @return array<int, list<array{teamId: int, position: int, played: int, wins: int, losses: int, pointsFor: int, pointsAgainst: int, qualified: bool}>>
     */
    private function groupRows(TournamentStage $stage): array
    {
        $days = $this->writer->days($stage);
        $matchesByGroup = [];
        foreach ($days as $index => $day) {
            $seenInGroup = [];
            foreach ($this->writer->orderedMatches($day) as $match) {
                $home = $match->getTeam1();
                $away = $match->getTeam2();
                if ($home === null || $away === null || !$match->isFinished()) {
                    continue;
                }
                $groupNumber = $this->groupOf($stage, (int) $home->getId());
                $order = $seenInGroup[$groupNumber] ?? 0;
                $seenInGroup[$groupNumber] = $order + 1;
                $matchesByGroup[$groupNumber][] = [
                    'team1' => (int) $home->getId(),
                    'team2' => (int) $away->getId(),
                    'score1' => (int) $match->getScore1(),
                    'score2' => (int) $match->getScore2(),
                    'role' => $this->poolRole($index, $order),
                ];
            }
        }
        $ranked = [];
        foreach ($this->roster->idsByGroup($stage) as $groupNumber => $teamIds) {
            $ranked[$groupNumber] = $this->groupRanking->rank($teamIds, $matchesByGroup[$groupNumber] ?? []);
        }

        return $ranked;
    }

    private function groupOf(TournamentStage $stage, int $teamId): int
    {
        foreach ($this->roster->idsByGroup($stage) as $groupNumber => $teamIds) {
            if (in_array($teamId, $teamIds, true)) {
                return $groupNumber;
            }
        }

        return 1;
    }

    private function poolRole(int $dayIndex, int $matchIndexInGroup): string
    {
        if ($dayIndex === 1) {
            return $matchIndexInGroup === 0 ? 'winners' : 'losers';
        }
        if ($dayIndex === 2) {
            return 'barrage';
        }

        return 'opening';
    }
}
