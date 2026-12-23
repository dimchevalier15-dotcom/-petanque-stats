<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Dto\Response\TournamentRankingResponse;
use App\Entity\TournamentDay;
use App\Entity\TournamentStage;
use App\Enum\TournamentPlayoffRound;
use App\Enum\TournamentSystem;
use App\Service\Tournament\KnockoutDraw;
use App\Service\Tournament\PlayoffSeeding;
use App\Service\Tournament\TournamentRuleException;

final class DoubleEliminationStageEngine implements StageEngine
{
    public function __construct(
        private StageRoster $roster,
        private StageRoundWriter $writer,
        private StageRankingFactory $rankingFactory,
        private KnockoutDraw $draw,
        private PlayoffSeeding $seeding,
    ) {
    }

    public function supports(TournamentSystem $system): bool
    {
        return $system === TournamentSystem::DOUBLE_ELIMINATION;
    }

    public function start(TournamentStage $stage): void
    {
        $this->generateNext($stage);
    }

    public function generateNext(TournamentStage $stage): void
    {
        $days = $this->keyedDays($stage);
        if ($days === []) {
            $order = $this->roster->bracketIds($stage);
            $first = $this->draw->opening($order);
            $this->writer->persist(
                $stage,
                $this->roster->teams($stage),
                1,
                $first['pairs'],
                $first['byes'],
                [],
                $order,
                'wb-1',
                null,
                null,
                $this->roundName(count($first['pairs']), count($first['byes'])),
            );

            return;
        }
        $this->assertScored($days);
        if (isset($days['gf-reset'])) {
            throw new TournamentRuleException('tournament_complete', 'The double-elimination bracket is complete.', 422);
        }
        if (isset($days['gf'])) {
            $this->afterGrandFinal($stage, $days);

            return;
        }
        $wbChampion = $this->winnersChampion($days);
        $lbAlive = $this->losersAlive($days);
        if ($wbChampion !== null && count($lbAlive) === 1) {
            $this->writer->persist(
                $stage,
                $this->roster->teams($stage),
                count($this->writer->days($stage)) + 1,
                [[$wbChampion, $lbAlive[0]]],
                [],
                [],
                [$wbChampion, $lbAlive[0]],
                'gf',
                null,
                null,
                TournamentPlayoffRound::FINAL,
            );

            return;
        }
        $created = $this->advanceWinners($stage, $days);
        $created = $this->advanceLosers($stage, $days) || $created;
        if (!$created) {
            throw new TournamentRuleException('round_not_ready', 'Score every match of the current round before generating the next one.', 422);
        }
    }

    public function isComplete(TournamentStage $stage): bool
    {
        $days = $this->keyedDays($stage);
        if (isset($days['gf-reset'])) {
            return $this->writer->dayIsScored($days['gf-reset']);
        }
        if (!isset($days['gf']) || !$this->writer->dayIsScored($days['gf'])) {
            return false;
        }
        $outcomes = $this->writer->outcomes($days['gf']);
        if ($outcomes === null) {
            return false;
        }
        $wbChampion = $this->winnersChampion($days);

        return $outcomes[0]['winner'] === $wbChampion;
    }

    public function ranking(TournamentStage $stage): TournamentRankingResponse
    {
        $places = $this->places($stage);
        $rows = [];
        foreach ($this->roster->seededIds($stage) as $teamId) {
            $rows[] = [
                'teamId' => $teamId,
                'qualified' => ($places[$teamId] ?? 99) === 1,
            ];
        }
        usort($rows, static fn (array $left, array $right): int => ($places[$left['teamId']] ?? 999) <=> ($places[$right['teamId']] ?? 999));

        return $this->rankingFactory->build($stage, $rows);
    }

    public function qualified(TournamentStage $stage): array
    {
        $qualified = [];
        foreach ($this->ranking($stage)->rows as $index => $row) {
            $qualified[] = ['teamId' => $row->teamId, 'seedRank' => $index + 1, 'groupNumber' => 1];
        }

        return $qualified;
    }

    /**
     * @param array<string, TournamentDay> $days
     */
    private function afterGrandFinal(TournamentStage $stage, array $days): void
    {
        $outcomes = $this->writer->outcomes($days['gf']);
        if ($outcomes === null) {
            throw new TournamentRuleException('round_not_ready', 'Score every match of the current round before generating the next one.', 422);
        }
        $wbChampion = $this->winnersChampion($days);
        if ($outcomes[0]['winner'] === $wbChampion) {
            throw new TournamentRuleException('tournament_complete', 'The double-elimination bracket is complete.', 422);
        }
        $this->writer->persist(
            $stage,
            $this->roster->teams($stage),
            count($this->writer->days($stage)) + 1,
            [[$outcomes[0]['winner'], $outcomes[0]['loser']]],
            [],
            [],
            [$outcomes[0]['winner'], $outcomes[0]['loser']],
            'gf-reset',
            null,
            null,
            TournamentPlayoffRound::FINAL,
        );
    }

    /**
     * @param array<string, TournamentDay> $days
     */
    private function advanceWinners(TournamentStage $stage, array $days): bool
    {
        $last = $this->lastPrefixed($days, 'wb-');
        if ($last === null) {
            return false;
        }
        $winners = $this->writer->winners($last);
        if ($winners === null) {
            return false;
        }
        $advancers = $last->getBracketKey() === 'wb-1'
            ? $this->draw->advanceOpening($this->draw->opening($this->roster->bracketIds($stage))['slots'], $winners)
            : $this->draw->advancers($winners, $last->getByeTeamIds());
        if (count($advancers) < 2) {
            return false;
        }
        $nextNumber = $this->prefixCount($days, 'wb-') + 1;
        if (isset($days['wb-'.$nextNumber])) {
            return false;
        }
        $next = $this->draw->firstRound($advancers);
        $this->writer->persist(
            $stage,
            $this->roster->teams($stage),
            count($this->writer->days($stage)) + 1,
            $next['pairs'],
            $next['byes'],
            [],
            $advancers,
            'wb-'.$nextNumber,
            null,
            null,
            $this->roundName(count($next['pairs']), count($next['byes'])),
        );

        return true;
    }

    /**
     * @param array<string, TournamentDay> $days
     */
    private function advanceLosers(TournamentStage $stage, array $days): bool
    {
        $alive = $this->losersAlive($days);
        if (count($alive) < 2) {
            return false;
        }
        $nextNumber = $this->prefixCount($days, 'lb-') + 1;
        if (isset($days['lb-'.$nextNumber])) {
            return false;
        }
        $next = $this->draw->firstRound($alive);
        $this->writer->persist(
            $stage,
            $this->roster->teams($stage),
            count($this->writer->days($stage)) + 1,
            $next['pairs'],
            $next['byes'],
            [],
            $alive,
            'lb-'.$nextNumber,
        );

        return true;
    }

    /**
     * @param array<string, TournamentDay> $days
     */
    private function winnersChampion(array $days): ?int
    {
        $last = $this->lastPrefixed($days, 'wb-');
        if ($last === null) {
            return null;
        }
        $winners = $this->writer->winners($last);
        if ($winners === null) {
            return null;
        }
        $advancers = $this->draw->advancers($winners, $last->getByeTeamIds());

        return count($advancers) === 1 ? $advancers[0] : null;
    }

    /**
     * @param array<string, TournamentDay> $days
     * @return list<int>
     */
    private function losersAlive(array $days): array
    {
        $ordered = array_values($days);
        usort($ordered, static fn (TournamentDay $left, TournamentDay $right): int => $left->getNumber() <=> $right->getNumber());
        $alive = [];
        foreach ($ordered as $day) {
            $key = $day->getBracketKey() ?? '';
            if (str_starts_with($key, 'wb-')) {
                $outcomes = $this->writer->outcomes($day);
                if ($outcomes === null) {
                    continue;
                }
                foreach ($outcomes as $outcome) {
                    $alive[] = $outcome['loser'];
                }
                continue;
            }
            if (!str_starts_with($key, 'lb-')) {
                continue;
            }
            $winners = $this->writer->winners($day);
            if ($winners === null) {
                return [];
            }
            $alive = $this->draw->advancers($winners, $day->getByeTeamIds());
        }

        return array_values(array_unique($alive));
    }

    /**
     * @return array<int, int>
     */
    private function places(TournamentStage $stage): array
    {
        $days = $this->keyedDays($stage);
        $places = [];
        $rank = count($this->roster->seededIds($stage));
        foreach ($this->writer->days($stage) as $day) {
            $key = $day->getBracketKey() ?? '';
            if (!str_starts_with($key, 'lb-')) {
                continue;
            }
            $outcomes = $this->writer->outcomes($day);
            if ($outcomes === null) {
                continue;
            }
            foreach ($outcomes as $outcome) {
                $places[$outcome['loser']] = $rank;
                --$rank;
            }
        }
        $finalKey = isset($days['gf-reset']) ? 'gf-reset' : (isset($days['gf']) ? 'gf' : null);
        if ($finalKey !== null) {
            $outcomes = $this->writer->outcomes($days[$finalKey]);
            if ($outcomes !== null) {
                $places[$outcomes[0]['winner']] = 1;
                $places[$outcomes[0]['loser']] = 2;
            }
        }

        return $places;
    }

    /**
     * @return array<string, TournamentDay>
     */
    private function keyedDays(TournamentStage $stage): array
    {
        $days = [];
        foreach ($this->writer->days($stage) as $day) {
            $key = $day->getBracketKey();
            if ($key !== null) {
                $days[$key] = $day;
            }
        }

        return $days;
    }

    /**
     * @param array<string, TournamentDay> $days
     */
    private function lastPrefixed(array $days, string $prefix): ?TournamentDay
    {
        $last = null;
        $lastNumber = 0;
        foreach ($days as $key => $day) {
            if (!str_starts_with($key, $prefix)) {
                continue;
            }
            $number = (int) substr($key, strlen($prefix));
            if ($number >= $lastNumber) {
                $lastNumber = $number;
                $last = $day;
            }
        }

        return $last;
    }

    /**
     * @param array<string, TournamentDay> $days
     */
    private function prefixCount(array $days, string $prefix): int
    {
        $count = 0;
        foreach (array_keys($days) as $key) {
            if (str_starts_with($key, $prefix)) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * @param array<string, TournamentDay> $days
     */
    private function assertScored(array $days): void
    {
        foreach ($days as $day) {
            if (!$this->writer->dayIsScored($day)) {
                throw new TournamentRuleException('round_not_ready', 'Score every match of the current round before generating the next one.', 422);
            }
        }
    }

    private function roundName(int $pairCount, int $byeCount): ?TournamentPlayoffRound
    {
        if ($pairCount === 1 && $byeCount === 0) {
            return TournamentPlayoffRound::FINAL;
        }

        return $this->seeding->roundName($pairCount);
    }
}
