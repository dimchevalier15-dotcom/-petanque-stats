<?php

declare(strict_types=1);

namespace App\Service\Tournament;

final class SwissStanding
{
    /**
     * @param list<int> $teamIds
     * @param list<array{0: int, 1: int, 2: int, 3: int}> $scoredMatches
     * @param list<int> $byeTeamIds
     * @return list<array{teamId: int, wins: int, played: int, losses: int}>
     */
    public function rank(array $teamIds, array $scoredMatches, array $byeTeamIds): array
    {
        $wins = [];
        $played = [];
        $matchWins = [];
        foreach ($teamIds as $teamId) {
            $wins[$teamId] = 0;
            $played[$teamId] = 0;
            $matchWins[$teamId] = 0;
        }
        foreach ($byeTeamIds as $teamId) {
            if (isset($wins[$teamId])) {
                ++$wins[$teamId];
            }
        }
        foreach ($scoredMatches as [$home, $away, $score1, $score2]) {
            if (!isset($wins[$home], $wins[$away])) {
                continue;
            }
            if ($score1 === $score2) {
                if ($score1 === 0) {
                    // 0-0 is a double loss: both teams played and neither wins.
                    ++$played[$home];
                    ++$played[$away];
                }
                continue;
            }
            ++$played[$home];
            ++$played[$away];
            $winner = $score1 > $score2 ? $home : $away;
            ++$wins[$winner];
            ++$matchWins[$winner];
        }
        $rows = [];
        foreach ($teamIds as $teamId) {
            $rows[] = [
                'teamId' => $teamId,
                'wins' => $wins[$teamId],
                'played' => $played[$teamId],
                'losses' => $played[$teamId] - $matchWins[$teamId],
            ];
        }
        usort($rows, static function (array $left, array $right): int {
            return $right['wins'] <=> $left['wins'] ?: $left['teamId'] <=> $right['teamId'];
        });

        return $rows;
    }

    /**
     * @param list<array{teamId: int, wins: int, played: int, losses: int}> $rows
     */
    public function cutoffTied(array $rows, int $qualifiers): bool
    {
        if ($qualifiers <= 0 || $qualifiers >= count($rows)) {
            return false;
        }

        return $rows[$qualifiers - 1]['wins'] === $rows[$qualifiers]['wins'];
    }
}
