<?php

declare(strict_types=1);

namespace App\Service\Tournament;

final class FullRankingRound
{
    /**
     * @param list<int> $orderedTeamIds
     * @param list<int> $winners winners in pair order
     * @return array{upper: list<int>, lower: list<int>, upperFrom: int, lowerFrom: int, exempts: list<int>, pairs: list<array{0: int, 1: int}>}
     */
    public function split(array $orderedTeamIds, array $winners, int $rankFrom): array
    {
        $shape = $this->describe(count($orderedTeamIds));
        $pairs = [];
        $losers = [];
        for ($index = 0; $index < $shape['playing']; $index += 2) {
            $home = $orderedTeamIds[$index];
            $away = $orderedTeamIds[$index + 1];
            $pairs[] = [$home, $away];
            $winner = $winners[intdiv($index, 2)];
            $losers[] = $winner === $home ? $away : $home;
        }
        $exempts = array_values(array_slice($orderedTeamIds, $shape['playing']));
        $upper = array_values([...$winners, ...$exempts]);

        return [
            'upper' => $upper,
            'lower' => $losers,
            'upperFrom' => $rankFrom,
            'lowerFrom' => $rankFrom + count($upper),
            'exempts' => $exempts,
            'pairs' => $pairs,
        ];
    }

    /**
     * @return array{kind: string, playing: int, exempt: int}
     */
    public function describe(int $teamCount): array
    {
        if ($teamCount < 2) {
            throw new PairingImpossibleException('A ranking branch needs two teams.');
        }
        if ($teamCount === 2) {
            return ['kind' => 'final', 'playing' => 2, 'exempt' => 0];
        }
        if ($teamCount % 4 === 0) {
            return ['kind' => 'classic', 'playing' => $teamCount, 'exempt' => 0];
        }
        if ($teamCount % 2 === 0) {
            return ['kind' => 'cadrage', 'playing' => 4, 'exempt' => $teamCount - 4];
        }

        return ['kind' => 'cadrage', 'playing' => 2, 'exempt' => $teamCount - 2];
    }
}
