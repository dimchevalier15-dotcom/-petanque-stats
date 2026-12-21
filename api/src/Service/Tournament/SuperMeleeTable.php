<?php

declare(strict_types=1);

namespace App\Service\Tournament;

/**
 * Chooses the match sizes of one Super Mêlée round, and the team sizes of a Mêlée draw.
 *
 * Everyone plays. A 1 versus 1, or a one-player team, is used only when nothing
 * else fits. Among the remaining plans, the chosen format comes first: 2 versus 2
 * in doublette, 3 versus 3 in triplette. The rest is filled with the other full
 * format, then with 3 versus 2.
 */
final class SuperMeleeTable
{
    public const MIN_PLAYERS = 4;

    /**
     * @return array{missing: int, byes: int, groups: list<int>}
     */
    public function plan(int $playerCount, int $playersPerTeam): array
    {
        if ($playerCount < self::MIN_PLAYERS) {
            return [
                'missing' => self::MIN_PLAYERS - max(0, $playerCount),
                'byes' => 0,
                'groups' => [],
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
                    $better = $singleCount < $bestSingles
                        || ($singleCount === $bestSingles && $target > $bestTarget)
                        || ($singleCount === $bestSingles && $target === $bestTarget && $other > $bestOther)
                        || ($singleCount === $bestSingles && $target === $bestTarget && $other === $bestOther && $mixedCount < $bestMixed);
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

    /**
     * @return list<int>
     */
    public function teams(int $playerCount, int $playersPerTeam): array
    {
        if ($playerCount < self::MIN_PLAYERS) {
            return [];
        }

        $bestTarget = -1;
        $bestSingles = PHP_INT_MAX;
        $bestOther = -1;
        $pairTeams = 0;
        $tripleTeams = 0;
        $singleTeams = 0;
        $maxTriples = intdiv($playerCount, 3);
        for ($tripleCount = 0; $tripleCount <= $maxTriples; ++$tripleCount) {
            $afterTriples = $playerCount - (3 * $tripleCount);
            $maxPairs = intdiv($afterTriples, 2);
            for ($pairCount = 0; $pairCount <= $maxPairs; ++$pairCount) {
                $remain = $afterTriples - (2 * $pairCount);
                $teamCount = $tripleCount + $pairCount + $remain;
                if ($teamCount < 2) {
                    continue;
                }
                $target = $playersPerTeam === 2 ? $pairCount : $tripleCount;
                $other = $playersPerTeam === 2 ? $tripleCount : $pairCount;
                $better = $remain < $bestSingles
                    || ($remain === $bestSingles && $target > $bestTarget)
                    || ($remain === $bestSingles && $target === $bestTarget && $other > $bestOther);
                if (!$better) {
                    continue;
                }
                $bestTarget = $target;
                $bestSingles = $remain;
                $bestOther = $other;
                $pairTeams = $pairCount;
                $tripleTeams = $tripleCount;
                $singleTeams = $remain;
            }
        }

        $preferred = $playersPerTeam === 2 ? array_fill(0, $pairTeams, 2) : array_fill(0, $tripleTeams, 3);
        $otherTeams = $playersPerTeam === 2 ? array_fill(0, $tripleTeams, 3) : array_fill(0, $pairTeams, 2);

        return array_merge($preferred, $otherTeams, array_fill(0, $singleTeams, 1));
    }
}
