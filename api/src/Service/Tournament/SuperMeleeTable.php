<?php

declare(strict_types=1);

namespace App\Service\Tournament;

/**
 * Chooses the match sizes of one Super Mêlée round.
 *
 * Everyone plays. The draw uses as many matches of the chosen format as
 * possible: 2 versus 2 in doublette, 3 versus 3 in triplette. The remainder
 * is filled with 2 versus 3, with the other full format, or, only when nothing
 * else fits, with 1 versus 1. Three players play 2 versus 1.
 */
final class SuperMeleeTable
{
    public const MIN_PLAYERS = 2;

    /**
     * @return array{missing: int, byes: int, groups: list<int>}
     */
    public function plan(int $playerCount, int $playersPerTeam): array
    {
        if ($playerCount < self::MIN_PLAYERS) {
            return [
                'missing' => self::MIN_PLAYERS - max(0, $playerCount),
                'byes' => max(0, $playerCount),
                'groups' => [],
            ];
        }
        if ($playerCount === 3) {
            return [
                'missing' => 0,
                'byes' => 0,
                'groups' => [3],
            ];
        }

        $bestTarget = -1;
        $bestSingles = PHP_INT_MAX;
        $bestOther = -1;
        $bestMixed = PHP_INT_MAX;
        $doubles = 0;
        $triples = 0;
        $mixed = 0;
        $singles = 0;
        $maxDoubles = intdiv($playerCount, 4);
        for ($doubleCount = 0; $doubleCount <= $maxDoubles; ++$doubleCount) {
            $afterDoubles = $playerCount - (4 * $doubleCount);
            $maxTriples = intdiv($afterDoubles, 6);
            for ($tripleCount = 0; $tripleCount <= $maxTriples; ++$tripleCount) {
                $afterTriples = $afterDoubles - (6 * $tripleCount);
                $maxMixed = intdiv($afterTriples, 5);
                for ($mixedCount = 0; $mixedCount <= $maxMixed; ++$mixedCount) {
                    $remain = $afterTriples - (5 * $mixedCount);
                    if ($remain < 0 || $remain % 2 !== 0) {
                        continue;
                    }
                    $singleCount = intdiv($remain, 2);
                    $target = $playersPerTeam === 2 ? $doubleCount : $tripleCount;
                    $other = $playersPerTeam === 2 ? $tripleCount : $doubleCount;
                    $better = $target > $bestTarget
                        || ($target === $bestTarget && $singleCount < $bestSingles)
                        || ($target === $bestTarget && $singleCount === $bestSingles && $other > $bestOther)
                        || ($target === $bestTarget && $singleCount === $bestSingles && $other === $bestOther && $mixedCount < $bestMixed);
                    if (!$better) {
                        continue;
                    }
                    $bestTarget = $target;
                    $bestSingles = $singleCount;
                    $bestOther = $other;
                    $bestMixed = $mixedCount;
                    $doubles = $doubleCount;
                    $triples = $tripleCount;
                    $mixed = $mixedCount;
                    $singles = $singleCount;
                }
            }
        }

        $preferred = $playersPerTeam === 2 ? array_fill(0, $doubles, 4) : array_fill(0, $triples, 6);
        $otherGroups = $playersPerTeam === 2 ? array_fill(0, $triples, 6) : array_fill(0, $doubles, 4);

        return [
            'missing' => 0,
            'byes' => 0,
            'groups' => array_merge(
                $preferred,
                $otherGroups,
                array_fill(0, $mixed, 5),
                array_fill(0, $singles, 2),
            ),
        ];
    }
}
