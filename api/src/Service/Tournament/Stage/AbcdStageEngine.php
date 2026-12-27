<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Dto\Response\TournamentRankingResponse;
use App\Entity\TournamentDay;
use App\Entity\TournamentStage;
use App\Enum\TournamentSystem;
use App\Service\Tournament\FullRankingRound;
use App\Service\Tournament\KnockoutDraw;
use App\Service\Tournament\TournamentRuleException;

final class AbcdStageEngine implements PlacingStageEngine
{
    public function __construct(
        private StageRoster $roster,
        private StageRoundWriter $writer,
        private StageRankingFactory $rankingFactory,
        private FullRankingRound $fullRanking,
        private KnockoutDraw $draw,
    ) {
    }

    public function supports(TournamentSystem $system): bool
    {
        return $system === TournamentSystem::ABCD;
    }

    public function start(TournamentStage $stage): void
    {
        $this->generateNext($stage);
    }

    public function generateNext(TournamentStage $stage): void
    {
        $days = $this->keyedDays($stage);
        $root = isset($days['R']) ? $days['R']->getDrawOrder() : $this->openingOrder($stage);
        $created = 0;
        $nextNumber = count($this->writer->days($stage)) + 1;
        $this->materialize($stage, $days, 'R', $root, 1, $created, $nextNumber);
        if ($created > 0) {
            return;
        }
        if ($this->branchComplete($days, 'R', $root, 1)) {
            throw new TournamentRuleException('tournament_complete', 'Every ranking place is already decided.', 422);
        }
        throw new TournamentRuleException('round_not_ready', 'Score the current matches before generating the next round.', 422);
    }

    public function isComplete(TournamentStage $stage): bool
    {
        $days = $this->keyedDays($stage);
        if (!isset($days['R'])) {
            return false;
        }

        return $this->branchComplete($days, 'R', $days['R']->getDrawOrder(), 1);
    }

    public function places(TournamentStage $stage): array
    {
        $places = [];
        $days = $this->keyedDays($stage);
        if (isset($days['R'])) {
            $this->collectPlaces($days, 'R', $days['R']->getDrawOrder(), 1, $places);
        }

        return $places;
    }

    public function ranking(TournamentStage $stage): TournamentRankingResponse
    {
        $places = $this->places($stage);
        $rows = [];
        foreach ($this->roster->seededIds($stage) as $teamId) {
            $rows[] = ['teamId' => $teamId, 'qualified' => ($places[$teamId] ?? 99) === 1];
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
     * @return list<int>
     */
    private function openingOrder(TournamentStage $stage): array
    {
        $seeded = $this->roster->bracketIds($stage);
        $shape = $this->fullRanking->describe(count($seeded));
        if ($shape['kind'] === 'cadrage') {
            return $seeded;
        }
        $order = [];
        foreach ($this->draw->opening($seeded)['slots'] as $teamId) {
            if ($teamId !== null) {
                $order[] = $teamId;
            }
        }

        return $order;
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
     * @param list<int> $teamIds
     */
    private function materialize(TournamentStage $stage, array &$days, string $key, array $teamIds, int $rankFrom, int &$created, int &$nextNumber): void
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
            $days[$key] = $this->writer->persist(
                $stage,
                $this->roster->teams($stage),
                $nextNumber,
                $pairs,
                [],
                array_values(array_slice($teamIds, $shape['playing'])),
                $teamIds,
                $key,
                $rankFrom,
                $rankFrom + count($teamIds) - 1,
            );
            ++$created;
            ++$nextNumber;

            return;
        }
        $winners = $this->writer->winners($day);
        if ($winners === null) {
            return;
        }
        $split = $this->fullRanking->split($day->getDrawOrder(), $winners, $day->getRankFrom() ?? $rankFrom);
        $this->materialize($stage, $days, $key.'/W', $split['upper'], $split['upperFrom'], $created, $nextNumber);
        $this->materialize($stage, $days, $key.'/L', $split['lower'], $split['lowerFrom'], $created, $nextNumber);
    }

    /**
     * @param array<string, TournamentDay> $days
     * @param list<int> $teamIds
     */
    private function branchComplete(array $days, string $key, array $teamIds, int $rankFrom): bool
    {
        if (count($teamIds) < 2) {
            return true;
        }
        $day = $days[$key] ?? null;
        if (!$day instanceof TournamentDay) {
            return false;
        }
        $winners = $this->writer->winners($day);
        if ($winners === null) {
            return false;
        }
        $split = $this->fullRanking->split($day->getDrawOrder(), $winners, $day->getRankFrom() ?? $rankFrom);

        return $this->branchComplete($days, $key.'/W', $split['upper'], $split['upperFrom'])
            && $this->branchComplete($days, $key.'/L', $split['lower'], $split['lowerFrom']);
    }

    /**
     * @param array<string, TournamentDay> $days
     * @param list<int> $teamIds
     * @param array<int, int> $places
     */
    private function collectPlaces(array $days, string $key, array $teamIds, int $rankFrom, array &$places): void
    {
        if (count($teamIds) === 1) {
            $places[$teamIds[0]] = $rankFrom;

            return;
        }
        $day = $days[$key] ?? null;
        if (!$day instanceof TournamentDay) {
            return;
        }
        $winners = $this->writer->winners($day);
        if ($winners === null) {
            return;
        }
        $split = $this->fullRanking->split($day->getDrawOrder(), $winners, $day->getRankFrom() ?? $rankFrom);
        $this->collectPlaces($days, $key.'/W', $split['upper'], $split['upperFrom'], $places);
        $this->collectPlaces($days, $key.'/L', $split['lower'], $split['lowerFrom'], $places);
    }
}
