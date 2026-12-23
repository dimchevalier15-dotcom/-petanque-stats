<?php

declare(strict_types=1);

namespace App\Service\Tournament;

final class KnockoutDraw
{
    public function __construct(private PlayoffSeeding $seeding = new PlayoffSeeding())
    {
    }

    /**
     * First round of a seeded field. Best seeds meet the weakest, and the top seeds
     * receive the byes when the field is not a power of two.
     *
     * @param list<int> $seededTeamIds best seed first
     * @return array{pairs: list<array{0: int, 1: int}>, byes: list<int>, slots: list<int|null>}
     */
    public function opening(array $seededTeamIds): array
    {
        $count = count($seededTeamIds);
        $size = $this->nextPowerOfTwo(max(2, $count));
        $slots = [];
        foreach ($this->seeding->seedOrder($size) as $seed) {
            $slots[] = $seed <= $count ? $seededTeamIds[$seed - 1] : null;
        }
        $pairs = [];
        $byes = [];
        for ($index = 0; $index < $size; $index += 2) {
            $home = $slots[$index];
            $away = $slots[$index + 1];
            if ($home !== null && $away !== null) {
                $pairs[] = [$home, $away];
            } elseif ($home !== null || $away !== null) {
                $byes[] = $home ?? $away;
            }
        }

        return [
            'pairs' => $pairs,
            'byes' => $byes,
            'slots' => $slots,
        ];
    }

    /**
     * Later rounds keep the bracket order already produced by the previous round.
     *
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
     * @param list<int|null> $slots
     * @param list<int> $winners
     * @return list<int>
     */
    public function advanceOpening(array $slots, array $winners): array
    {
        $advancers = [];
        $winnerIndex = 0;
        $slotCount = count($slots);
        for ($index = 0; $index < $slotCount; $index += 2) {
            $home = $slots[$index];
            $away = $slots[$index + 1];
            if ($home !== null && $away !== null) {
                $advancers[] = $winners[$winnerIndex];
                ++$winnerIndex;
                continue;
            }
            if ($home !== null || $away !== null) {
                $advancers[] = $home ?? $away;
            }
        }

        return $advancers;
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
