<?php

declare(strict_types=1);

namespace App\Service\Tournament\Record;

use App\Dto\Response\TournamentResultResponse;
use App\Enum\TournamentResultLevel;

/**
 * Only the place where a team leaves the tournament counts:
 * winning the Swiss rounds then losing a quarter-final is a quarter-final.
 */
final class TournamentOutcomeCalculator
{
    /**
     * @param list<StageStanding> $stages in playing order
     */
    public function result(array $stages, int $teamId): ?TournamentResultResponse
    {
        $last = null;
        foreach ($stages as $index => $stage) {
            if (in_array($teamId, $stage->teamIds, true)) {
                $last = $index;
            }
        }
        if ($last === null) {
            return null;
        }
        $stage = $stages[$last];
        $rank = $stage->ranks[$teamId] ?? null;
        if ($rank === null) {
            return null;
        }
        if ($last < count($stages) - 1) {
            return $this->eliminatedBeforeTheEnd($stage, $stages[$last + 1], $rank);
        }
        if ($stage->severalPools) {
            return new TournamentResultResponse(TournamentResultLevel::POOL->value, null, $rank);
        }

        return new TournamentResultResponse($this->level($rank, $stage->elimination)->value, $rank, null);
    }

    /**
     * How many teams the place is measured against — the last stage the team played in,
     * not the whole registration list.
     *
     * @param list<StageStanding> $stages in playing order
     */
    public function fieldSize(array $stages, int $teamId): ?int
    {
        $last = null;
        foreach ($stages as $index => $stage) {
            if (in_array($teamId, $stage->teamIds, true)) {
                $last = $index;
            }
        }
        if ($last === null) {
            return null;
        }
        $stage = $stages[$last];
        if (!array_key_exists($teamId, $stage->ranks)) {
            return null;
        }
        if ($stage->severalPools) {
            return $stage->poolSizeByTeam[$teamId] ?? null;
        }

        return count($stage->teamIds);
    }

    /**
     * Placed behind every qualified team, and never counted as a podium or a final round.
     */
    private function eliminatedBeforeTheEnd(StageStanding $stage, StageStanding $next, int $rank): TournamentResultResponse
    {
        $better = 0;
        foreach (array_diff($stage->teamIds, $next->teamIds) as $otherId) {
            if (($stage->ranks[$otherId] ?? PHP_INT_MAX) < $rank) {
                ++$better;
            }
        }

        return new TournamentResultResponse(
            TournamentResultLevel::RANKED->value,
            count($next->teamIds) + 1 + $better,
            null,
        );
    }

    private function level(int $place, bool $elimination): TournamentResultLevel
    {
        return match (true) {
            $place === 1 => TournamentResultLevel::WINNER,
            $place === 2 => TournamentResultLevel::RUNNER_UP,
            $place === 3 => TournamentResultLevel::THIRD,
            $elimination && $place >= 5 && $place <= 8 => TournamentResultLevel::QUARTER,
            $elimination && $place >= 9 && $place <= 16 => TournamentResultLevel::ROUND_OF_16,
            default => TournamentResultLevel::RANKED,
        };
    }
}
