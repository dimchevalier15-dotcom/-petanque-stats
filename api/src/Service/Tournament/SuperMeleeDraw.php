<?php

declare(strict_types=1);

namespace App\Service\Tournament;

/**
 * Builds one round of Super Mêlée.
 *
 * Everyone plays. A 1 versus 1 is used only when nothing else fits.
 * Among the remaining plans, as many matches as possible use the chosen format.
 * Partner repeats are avoided before opponent repeats.
 */
final class SuperMeleeDraw
{
    private const PARTNER_WEIGHT = 10000;

    private const OPPONENT_WEIGHT = 1;

    private const BYE_WEIGHT = 10000;

    private const ATTEMPTS = 48;

    private const IMPROVEMENTS = 40;

    public function __construct(private SuperMeleeTable $tables = new SuperMeleeTable())
    {
    }

    /**
     * @param list<int> $playerIds
     * @param array<string, int> $partnerCounts
     * @param array<string, int> $opponentCounts
     * @param array<int, int> $byeCounts
     * @return list<array{home: list<int>, away: list<int>}>
     */
    public function arrange(
        array $playerIds,
        int $playersPerTeam,
        array $partnerCounts,
        array $opponentCounts,
        array $byeCounts = [],
    ): array {
        $players = array_values($playerIds);
        $plan = $this->tables->plan(count($players), $playersPerTeam);
        if ($playersPerTeam < 2 || $plan['groups'] === [] || count($players) !== count(array_unique($players))) {
            throw new \InvalidArgumentException('Player count does not fill complete matches.');
        }
        $best = null;
        $bestCost = PHP_INT_MAX;
        for ($attempt = 0; $attempt < self::ATTEMPTS; ++$attempt) {
            $byes = $this->chooseByes($players, $plan['byes'], $byeCounts);
            $playing = array_values(array_diff($players, $byes));
            shuffle($playing);
            $arranged = [];
            $offset = 0;
            foreach ($plan['groups'] as $groupSize) {
                $arranged[] = $this->bestSplit(array_slice($playing, $offset, $groupSize), $partnerCounts, $opponentCounts);
                $offset += $groupSize;
            }
            $arranged = $this->improve($arranged, $partnerCounts, $opponentCounts);
            $cost = $this->costOf($arranged, $partnerCounts, $opponentCounts) + $this->byeCost($byes, $byeCounts);
            if ($cost < $bestCost) {
                $best = $arranged;
                $bestCost = $cost;
            }
            if ($bestCost === 0) {
                break;
            }
        }
        if ($best === null) {
            throw new \InvalidArgumentException('Player count does not fill complete matches.');
        }

        return $best;
    }

    /**
     * Players with fewer previous byes sit out first only when a bye is unavoidable.
     * Equal counts stay random.
     *
     * @param list<int> $playerIds
     * @param array<int, int> $byeCounts
     * @return list<int>
     */
    private function chooseByes(array $playerIds, int $byeCount, array $byeCounts): array
    {
        if ($byeCount === 0) {
            return [];
        }
        $ranked = [];
        foreach ($playerIds as $playerId) {
            $ranked[] = [$byeCounts[$playerId] ?? 0, random_int(0, PHP_INT_MAX), $playerId];
        }
        usort($ranked, static fn (array $left, array $right): int => $left[0] <=> $right[0] ?: $left[1] <=> $right[1]);
        $byes = [];
        foreach (array_slice($ranked, 0, $byeCount) as $row) {
            $byes[] = $row[2];
        }

        return $byes;
    }

    /**
     * @param list<int> $playerIds
     * @param array<int, int> $byeCounts
     */
    private function byeCost(array $playerIds, array $byeCounts): int
    {
        $cost = 0;
        foreach ($playerIds as $playerId) {
            $cost += ($byeCounts[$playerId] ?? 0) * self::BYE_WEIGHT;
        }

        return $cost;
    }

    /**
     * @param list<int> $group
     * @param array<string, int> $partnerCounts
     * @param array<string, int> $opponentCounts
     * @return array{home: list<int>, away: list<int>}
     */
    private function bestSplit(array $group, array $partnerCounts, array $opponentCounts): array
    {
        $group = array_values($group);
        $homeSizes = match (count($group)) {
            2 => [1],
            3 => [1, 2],
            4 => [2],
            5 => [2, 3],
            6 => [3],
            default => throw new \InvalidArgumentException('A match could not be split.'),
        };
        $anchor = $group[0];
        $best = null;
        $bestCost = PHP_INT_MAX;
        foreach ($homeSizes as $homeSize) {
            foreach ($this->choose(array_slice($group, 1), $homeSize - 1) as $partners) {
                $home = [$anchor, ...$partners];
                $candidate = [
                    'home' => $home,
                    'away' => array_values(array_diff($group, $home)),
                ];
                $cost = $this->matchCost($candidate, $partnerCounts, $opponentCounts);
                if ($cost < $bestCost) {
                    $best = $candidate;
                    $bestCost = $cost;
                }
            }
        }
        if ($best === null) {
            throw new \InvalidArgumentException('A match could not be split.');
        }
        sort($best['home']);
        sort($best['away']);

        return $best;
    }

    /**
     * @param list<array{home: list<int>, away: list<int>}> $matches
     * @param array<string, int> $partnerCounts
     * @param array<string, int> $opponentCounts
     * @return list<array{home: list<int>, away: list<int>}>
     */
    private function improve(array $matches, array $partnerCounts, array $opponentCounts): array
    {
        if (count($matches) < 2) {
            return $matches;
        }
        $cost = $this->costOf($matches, $partnerCounts, $opponentCounts);
        for ($step = 0; $step < self::IMPROVEMENTS && $cost > 0; ++$step) {
            $left = array_rand($matches);
            $right = array_rand($matches);
            if ($left === $right) {
                continue;
            }
            $groupA = array_merge($matches[$left]['home'], $matches[$left]['away']);
            $groupB = array_merge($matches[$right]['home'], $matches[$right]['away']);
            $indexA = array_rand($groupA);
            $indexB = array_rand($groupB);
            [$groupA[$indexA], $groupB[$indexB]] = [$groupB[$indexB], $groupA[$indexA]];
            $candidate = $matches;
            $candidate[$left] = $this->bestSplit($groupA, $partnerCounts, $opponentCounts);
            $candidate[$right] = $this->bestSplit($groupB, $partnerCounts, $opponentCounts);
            $nextCost = $this->costOf($candidate, $partnerCounts, $opponentCounts);
            if ($nextCost < $cost) {
                $matches = $candidate;
                $cost = $nextCost;
            }
        }

        return $matches;
    }

    /**
     * @param list<array{home: list<int>, away: list<int>}> $matches
     * @param array<string, int> $partnerCounts
     * @param array<string, int> $opponentCounts
     */
    private function costOf(array $matches, array $partnerCounts, array $opponentCounts): int
    {
        $cost = 0;
        foreach ($matches as $match) {
            $cost += $this->matchCost($match, $partnerCounts, $opponentCounts);
        }

        return $cost;
    }

    /**
     * @param array{home: list<int>, away: list<int>} $match
     * @param array<string, int> $partnerCounts
     * @param array<string, int> $opponentCounts
     */
    private function matchCost(array $match, array $partnerCounts, array $opponentCounts): int
    {
        $cost = $this->pairCost($match['home'], $partnerCounts, self::PARTNER_WEIGHT);
        $cost += $this->pairCost($match['away'], $partnerCounts, self::PARTNER_WEIGHT);
        foreach ($match['home'] as $home) {
            foreach ($match['away'] as $away) {
                $cost += $this->repeatCost($home, $away, $opponentCounts, self::OPPONENT_WEIGHT);
            }
        }

        return $cost;
    }

    /**
     * @param list<int> $players
     * @param array<string, int> $counts
     */
    private function pairCost(array $players, array $counts, int $weight): int
    {
        $cost = 0;
        $count = count($players);
        for ($left = 0; $left < $count; ++$left) {
            for ($right = $left + 1; $right < $count; ++$right) {
                $cost += $this->repeatCost($players[$left], $players[$right], $counts, $weight);
            }
        }

        return $cost;
    }

    /**
     * @param array<string, int> $counts
     */
    private function repeatCost(int $left, int $right, array $counts, int $weight): int
    {
        if ($left === $right) {
            return 100000;
        }
        $key = $left < $right ? $left.'-'.$right : $right.'-'.$left;

        return ($counts[$key] ?? 0) * $weight;
    }

    /**
     * @param list<int> $items
     * @return list<list<int>>
     */
    private function choose(array $items, int $size): array
    {
        if ($size === 0) {
            return [[]];
        }
        $found = [];
        $count = count($items);
        for ($index = 0; $index <= $count - $size; ++$index) {
            foreach ($this->choose(array_slice($items, $index + 1), $size - 1) as $tail) {
                $found[] = [$items[$index], ...$tail];
            }
        }

        return $found;
    }
}
