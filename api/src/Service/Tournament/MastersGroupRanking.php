<?php

declare(strict_types=1);

namespace App\Service\Tournament;

/**
 * Orders one Masters group of 4.
 * The winner of the winners match is the seed.
 * The barrage winner is second, its loser third, and the team with two losses last.
 */
final class MastersGroupRanking
{
    /**
     * @param list<int> $teamIds
     * @param list<array{team1: int, team2: int, score1: int, score2: int, role: string}> $matches
     * @return list<array{teamId: int, position: int, played: int, wins: int, losses: int, pointsFor: int, pointsAgainst: int, qualified: bool}>
     */
    public function rank(array $teamIds, array $matches): array
    {
        $stats = [];
        foreach ($teamIds as $teamId) {
            $stats[$teamId] = [
                'played' => 0,
                'wins' => 0,
                'losses' => 0,
                'pointsFor' => 0,
                'pointsAgainst' => 0,
                'bucket' => 2,
            ];
        }
        foreach ($matches as $match) {
            $this->apply($stats, $match['team1'], $match['team2'], $match['score1'], $match['score2'], $match['role']);
        }
        $ordered = array_keys($stats);
        usort($ordered, function (int $left, int $right) use ($stats): int {
            return [
                $stats[$left]['bucket'],
                -$stats[$left]['wins'],
                -($stats[$left]['pointsFor'] - $stats[$left]['pointsAgainst']),
                -$stats[$left]['pointsFor'],
                $left,
            ] <=> [
                $stats[$right]['bucket'],
                -$stats[$right]['wins'],
                -($stats[$right]['pointsFor'] - $stats[$right]['pointsAgainst']),
                -$stats[$right]['pointsFor'],
                $right,
            ];
        });
        $rows = [];
        foreach ($ordered as $index => $teamId) {
            $row = $stats[$teamId];
            $rows[] = [
                'teamId' => $teamId,
                'position' => $index + 1,
                'played' => $row['played'],
                'wins' => $row['wins'],
                'losses' => $row['losses'],
                'pointsFor' => $row['pointsFor'],
                'pointsAgainst' => $row['pointsAgainst'],
                'qualified' => $row['bucket'] <= 1,
            ];
        }

        return $rows;
    }

    /**
     * @param array<int, array{played: int, wins: int, losses: int, pointsFor: int, pointsAgainst: int, bucket: int}> $stats
     */
    private function apply(array &$stats, int $team1, int $team2, int $score1, int $score2, string $role): void
    {
        if (!isset($stats[$team1], $stats[$team2]) || $score1 === $score2) {
            return;
        }
        $winner = $score1 > $score2 ? $team1 : $team2;
        $loser = $winner === $team1 ? $team2 : $team1;
        foreach ([[$team1, $score1, $score2], [$team2, $score2, $score1]] as [$teamId, $scored, $conceded]) {
            ++$stats[$teamId]['played'];
            $stats[$teamId]['pointsFor'] += $scored;
            $stats[$teamId]['pointsAgainst'] += $conceded;
            if ($teamId === $winner) {
                ++$stats[$teamId]['wins'];
            } else {
                ++$stats[$teamId]['losses'];
            }
        }
        if ($role === 'winners') {
            $stats[$winner]['bucket'] = 0;
        } elseif ($role === 'barrage') {
            $stats[$winner]['bucket'] = 1;
            $stats[$loser]['bucket'] = 3;
        } elseif ($role === 'losers') {
            $stats[$loser]['bucket'] = 4;
        }
    }
}
