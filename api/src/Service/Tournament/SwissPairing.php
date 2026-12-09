<?php

declare(strict_types=1);

namespace App\Service\Tournament;

final class SwissPairing
{
    /**
     * @param list<int> $teamIds
     * @param array<int, int> $wins
     * @param array<int, int> $byeCounts
     * @param array<string, true> $playedPairs
     * @param list<int> $preferenceOrder
     */
    public function plan(array $teamIds, array $wins, array $byeCounts, array $playedPairs, array $preferenceOrder): SwissRoundPlan
    {
        if (count($teamIds) < 2) {
            throw new PairingImpossibleException('At least two teams are required.');
        }
        $rank = [];
        foreach ($preferenceOrder as $index => $teamId) {
            $rank[$teamId] = $index;
        }
        $bye = $this->bye($teamIds, $wins, $byeCounts, $rank);
        $playing = [];
        foreach ($teamIds as $teamId) {
            if ($teamId !== $bye) {
                $playing[] = $teamId;
            }
        }
        $pairs = $this->consume($this->groups($playing, $wins, $rank), [], $playedPairs);
        if ($pairs === null) {
            throw new PairingImpossibleException('No Swiss pairing avoids a rematch.');
        }

        return new SwissRoundPlan($pairs, $bye);
    }

    /**
     * @param list<int> $teamIds
     * @param array<int, int> $wins
     * @param array<int, int> $byeCounts
     * @param array<int, int> $rank
     */
    private function bye(array $teamIds, array $wins, array $byeCounts, array $rank): ?int
    {
        if (count($teamIds) % 2 === 0) {
            return null;
        }
        $lowest = null;
        foreach ($teamIds as $teamId) {
            $score = $wins[$teamId] ?? 0;
            if ($lowest === null || $score < $lowest) {
                $lowest = $score;
            }
        }
        $pool = [];
        foreach ($teamIds as $teamId) {
            if (($wins[$teamId] ?? 0) === $lowest) {
                $pool[] = $teamId;
            }
        }
        $fresh = [];
        foreach ($pool as $teamId) {
            if (($byeCounts[$teamId] ?? 0) === 0) {
                $fresh[] = $teamId;
            }
        }
        $eligible = $fresh !== [] ? $fresh : $pool;
        usort($eligible, static fn (int $left, int $right): int => ($rank[$left] ?? PHP_INT_MAX) <=> ($rank[$right] ?? PHP_INT_MAX));

        return $eligible[0];
    }

    /**
     * @param list<int> $teamIds
     * @param array<int, int> $wins
     * @param array<int, int> $rank
     * @return list<list<int>>
     */
    private function groups(array $teamIds, array $wins, array $rank): array
    {
        /** @var array<int, list<int>> $byWins */
        $byWins = [];
        foreach ($teamIds as $teamId) {
            $byWins[$wins[$teamId] ?? 0][] = $teamId;
        }
        krsort($byWins);
        $groups = [];
        foreach ($byWins as $ids) {
            usort($ids, static fn (int $left, int $right): int => ($rank[$left] ?? PHP_INT_MAX) <=> ($rank[$right] ?? PHP_INT_MAX));
            $groups[] = $ids;
        }

        return $groups;
    }

    /**
     * @param list<list<int>> $groups
     * @param list<int> $incoming
     * @param array<string, true> $blocked
     * @return list<array{0: int, 1: int}>|null
     */
    private function consume(array $groups, array $incoming, array $blocked): ?array
    {
        if ($groups === []) {
            if ($incoming === []) {
                return [];
            }
            if (count($incoming) % 2 === 1) {
                return null;
            }

            return $this->matchEven($incoming, $blocked);
        }
        $current = $incoming;
        foreach ($groups[0] as $teamId) {
            $current[] = $teamId;
        }
        $rest = array_slice($groups, 1);
        if (count($current) % 2 === 0) {
            $paired = $this->matchEven($current, $blocked);
            if ($paired !== null) {
                $next = $this->consume($rest, [], $blocked);
                if ($next !== null) {
                    return array_merge($paired, $next);
                }
            }

            return $this->dropTwo($current, $rest, $blocked);
        }
        foreach (array_reverse($current) as $dropped) {
            $stay = [];
            foreach ($current as $teamId) {
                if ($teamId !== $dropped) {
                    $stay[] = $teamId;
                }
            }
            $paired = $this->matchEven($stay, $blocked);
            if ($paired === null) {
                continue;
            }
            $next = $this->consume($rest, [$dropped], $blocked);
            if ($next === null) {
                continue;
            }

            return array_merge($paired, $next);
        }

        return null;
    }

    /**
     * @param list<int> $current
     * @param list<list<int>> $rest
     * @param array<string, true> $blocked
     * @return list<array{0: int, 1: int}>|null
     */
    private function dropTwo(array $current, array $rest, array $blocked): ?array
    {
        $candidates = array_reverse($current);
        $total = count($candidates);
        for ($left = 0; $left < $total; ++$left) {
            for ($right = $left + 1; $right < $total; ++$right) {
                $chosen = [$candidates[$left], $candidates[$right]];
                $dropped = array_flip($chosen);
                $stay = [];
                foreach ($current as $teamId) {
                    if (!isset($dropped[$teamId])) {
                        $stay[] = $teamId;
                    }
                }
                $paired = $this->matchEven($stay, $blocked);
                if ($paired === null) {
                    continue;
                }
                $next = $this->consume($rest, $chosen, $blocked);
                if ($next === null) {
                    continue;
                }

                return array_merge($paired, $next);
            }
        }

        return null;
    }

    /**
     * @param list<int> $ids
     * @param array<string, true> $blocked
     * @return list<array{0: int, 1: int}>|null
     */
    private function matchEven(array $ids, array $blocked): ?array
    {
        $ids = array_values($ids);
        if ($ids === []) {
            return [];
        }
        $first = array_shift($ids);
        foreach ($ids as $index => $partner) {
            if (isset($blocked[TournamentPairKey::of((int) $first, $partner)])) {
                continue;
            }
            $rest = $ids;
            array_splice($rest, $index, 1);
            $next = $this->matchEven($rest, $blocked);
            if ($next !== null) {
                array_unshift($next, [(int) $first, $partner]);

                return $next;
            }
        }

        return null;
    }
}
