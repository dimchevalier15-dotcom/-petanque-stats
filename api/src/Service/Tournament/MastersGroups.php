<?php

declare(strict_types=1);

namespace App\Service\Tournament;

/**
 * Masters groups of 4: a random opening, winners against winners,
 * losers against losers, then a barrage between the two teams on one win.
 */
final class MastersGroups
{
    public function acceptsTeamCount(int $teamCount): bool
    {
        return $teamCount >= 4 && $teamCount % 4 === 0;
    }

    /**
     * @param list<int> $shuffledTeamIds
     * @return list<array{0: int, 1: int}>
     */
    public function openingPairs(array $shuffledTeamIds): array
    {
        $pairs = [];
        $count = count($shuffledTeamIds);
        for ($index = 0; $index < $count; $index += 2) {
            $pairs[] = [$shuffledTeamIds[$index], $shuffledTeamIds[$index + 1]];
        }

        return $pairs;
    }

    /**
     * @param list<array{winner: int, loser: int}> $opening
     * @return list<array{0: int, 1: int}>
     */
    public function crossPairs(array $opening): array
    {
        $pairs = [];
        $count = count($opening);
        for ($index = 0; $index < $count; $index += 2) {
            $pairs[] = [$opening[$index]['winner'], $opening[$index + 1]['winner']];
            $pairs[] = [$opening[$index]['loser'], $opening[$index + 1]['loser']];
        }

        return $pairs;
    }

    /**
     * @param list<array{winner: int, loser: int}> $cross
     * @return list<array{0: int, 1: int}>
     */
    public function barragePairs(array $cross): array
    {
        $pairs = [];
        $count = count($cross);
        for ($index = 0; $index < $count; $index += 2) {
            $pairs[] = [$cross[$index]['loser'], $cross[$index + 1]['winner']];
        }

        return $pairs;
    }

    /**
     * @param list<array{winner: int, loser: int}> $cross
     * @param list<array{winner: int, loser: int}> $barrages
     * @return array{seeds: list<int>, barragistes: list<int>}
     */
    public function qualifiers(array $cross, array $barrages): array
    {
        $seeds = [];
        $count = count($cross);
        for ($index = 0; $index < $count; $index += 2) {
            $seeds[] = $cross[$index]['winner'];
        }
        $barragistes = [];
        foreach ($barrages as $match) {
            $barragistes[] = $match['winner'];
        }

        return ['seeds' => $seeds, 'barragistes' => $barragistes];
    }

    /**
     * @param list<int> $seeds
     * @param list<int> $barragistes
     * @return list<array{0: int, 1: int}>
     */
    public function firstKnockoutPairs(array $seeds, array $barragistes): array
    {
        $pairs = [];
        foreach ($seeds as $index => $seed) {
            $pairs[] = [$seed, $barragistes[$index]];
        }

        return $pairs;
    }
}
