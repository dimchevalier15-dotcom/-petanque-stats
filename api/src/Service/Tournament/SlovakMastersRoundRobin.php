<?php

declare(strict_types=1);

namespace App\Service\Tournament;

/**
 * Single round-robin. The first team stays fixed and the others rotate,
 * so every pair meets once and each team plays at most once per round.
 */
final class SlovakMastersRoundRobin
{
    public function roundCount(int $teamCount): int
    {
        if ($teamCount < 2) {
            return 0;
        }

        return $teamCount % 2 === 0 ? $teamCount - 1 : $teamCount;
    }

    /**
     * @param list<int> $teamIds
     * @return list<array{pairs: list<array{0: int, 1: int}>, byes: list<int>}>
     */
    public function rounds(array $teamIds): array
    {
        $ids = array_values($teamIds);
        if (count($ids) < 2) {
            return [];
        }
        if (count($ids) % 2 === 1) {
            $ids[] = 0;
        }
        $count = count($ids);
        $rotation = $ids;
        $rounds = [];
        for ($round = 0; $round < $count - 1; ++$round) {
            $pairs = [];
            $byes = [];
            for ($index = 0; $index < intdiv($count, 2); ++$index) {
                $home = $rotation[$index];
                $away = $rotation[$count - 1 - $index];
                if ($home === 0) {
                    $byes[] = $away;
                } elseif ($away === 0) {
                    $byes[] = $home;
                } else {
                    $pairs[] = [$home, $away];
                }
            }
            $rounds[] = ['pairs' => $pairs, 'byes' => $byes];
            $rest = array_slice($rotation, 1);
            $moved = array_pop($rest);
            array_unshift($rest, $moved);
            $rotation = array_merge([$rotation[0]], $rest);
        }

        return $rounds;
    }
}
