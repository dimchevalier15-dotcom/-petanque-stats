<?php

declare(strict_types=1);

namespace App\Service\Tournament;

final class KnockoutDraw
{
    /**
     * @param list<int> $orderedTeamIds
     * @return array{pairs: list<array{0: int, 1: int}>, byes: list<int>}
     */
    public function firstRound(array $orderedTeamIds): array
    {
        $count = count($orderedTeamIds);
        $size = $this->nextPowerOfTwo($count);
        $byeCount = $size - $count;
        $playingCount = $count - $byeCount;
        $pairs = [];
        for ($index = 0; $index < $playingCount; $index += 2) {
            $pairs[] = [$orderedTeamIds[$index], $orderedTeamIds[$index + 1]];
        }

        return [
            'pairs' => $pairs,
            'byes' => array_values(array_slice($orderedTeamIds, $playingCount)),
        ];
    }

    /**
     * @param list<int> $winners
     * @param list<int> $byes
     * @return list<int>
     */
    public function advancers(array $winners, array $byes): array
    {
        if (count($winners) === count($byes) && $byes !== []) {
            $ordered = [];
            foreach ($winners as $index => $winner) {
                $ordered[] = $winner;
                $ordered[] = $byes[$index];
            }

            return $ordered;
        }

        return array_values([...$winners, ...$byes]);
    }

    public function nextPowerOfTwo(int $count): int
    {
        $size = 1;
        while ($size < $count) {
            $size *= 2;
        }

        return $size;
    }
}
