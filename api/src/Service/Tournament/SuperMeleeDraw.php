<?php

declare(strict_types=1);

namespace App\Service\Tournament;

/**
 * Builds one round of Super Mêlée.
 *
 * Partner repeats are avoided before opponent repeats. Several random starts
 * keep a draw when a perfect variety is impossible.
 */
final class SuperMeleeDraw
{
    private const PARTNER_WEIGHT = 10000;

    private const OPPONENT_WEIGHT = 1;

    private const ATTEMPTS = 48;

    private const IMPROVEMENTS = 40;

    /**
     * @param list<int> $playerIds
     * @param array<string, int> $partnerCounts
     * @param array<string, int> $opponentCounts
     * @return list<array{home: list<int>, away: list<int>}>
     */
    public function arrange(array $playerIds, int $playersPerTeam, array $partnerCounts, array $opponentCounts): array
    {
        $players = array_values($playerIds);
        $groupSize = $playersPerTeam * 2;
        if ($playersPerTeam < 2 || $players === [] || count($players) % $groupSize !== 0 || count($players) !== count(array_unique($players))) {
            throw new \InvalidArgumentException('Player count does not fill complete matches.');
        }
        $best = null;
        $bestCost = PHP_INT_MAX;
        for ($attempt = 0; $attempt < self::ATTEMPTS; ++$attempt) {
            shuffle($players);
            $arranged = [];
            foreach (array_chunk($players, $groupSize) as $group) {
                $arranged[] = $this->bestSplit($group, $playersPerTeam, $partnerCounts, $opponentCounts);
            }
            $arranged = $this->improve($arranged, $playersPerTeam, $partnerCounts, $opponentCounts);
            $cost = $this->costOf($arranged, $partnerCounts, $opponentCounts);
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
     * @param list<int> $group
     * @param array<string, int> $partnerCounts
     * @param array<string, int> $opponentCounts
     * @return array{home: list<int>, away: list<int>}
     */
    private function bestSplit(array $group, int $playersPerTeam, array $partnerCounts, array $opponentCounts): array
    {
        $group = array_values($group);
        $anchor = $group[0];
        $best = null;
        $bestCost = PHP_INT_MAX;
        foreach ($this->choose(array_slice($group, 1), $playersPerTeam - 1) as $partners) {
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
    private function improve(array $matches, int $playersPerTeam, array $partnerCounts, array $opponentCounts): array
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
            $candidate[$left] = $this->bestSplit($groupA, $playersPerTeam, $partnerCounts, $opponentCounts);
            $candidate[$right] = $this->bestSplit($groupB, $playersPerTeam, $partnerCounts, $opponentCounts);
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
