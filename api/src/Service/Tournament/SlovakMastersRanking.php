<?php

declare(strict_types=1);

namespace App\Service\Tournament;

/**
 * Group ranking for Slovak Masters, in this order:
 * wins, head-to-head wins, head-to-head difference, head-to-head points,
 * overall difference, overall points, then the persisted draw.
 * Head-to-head uses only the teams that share the same number of wins.
 */
final class SlovakMastersRanking
{
    /**
     * @param list<int> $teamIds
     * @param list<array{0: int, 1: int, 2: int, 3: int}> $matches
     * @param array<int, int> $tieBreakOrder lower value ranks higher
     * @return list<array{teamId: int, position: int, played: int, wins: int, losses: int, pointsFor: int, pointsAgainst: int, pointsDifference: int}>
     */
    public function rank(array $teamIds, array $matches, array $tieBreakOrder): array
    {
        $stats = [];
        foreach ($teamIds as $teamId) {
            $stats[$teamId] = [
                'played' => 0,
                'wins' => 0,
                'losses' => 0,
                'pointsFor' => 0,
                'pointsAgainst' => 0,
            ];
        }
        $played = [];
        foreach ($matches as [$home, $away, $homeScore, $awayScore]) {
            if (!isset($stats[$home], $stats[$away]) || $homeScore === $awayScore) {
                continue;
            }
            $this->apply($stats, $home, $homeScore, $awayScore);
            $this->apply($stats, $away, $awayScore, $homeScore);
            $played[] = [$home, $away, $homeScore, $awayScore];
        }

        $byWins = [];
        foreach ($teamIds as $teamId) {
            $byWins[$stats[$teamId]['wins']][] = $teamId;
        }
        krsort($byWins);
        $ordered = [];
        foreach ($byWins as $bucket) {
            $headToHead = $this->headToHead($bucket, $played);
            usort($bucket, static function (int $left, int $right) use ($stats, $headToHead, $tieBreakOrder): int {
                return [
                    -$headToHead[$left]['wins'],
                    -($headToHead[$left]['pointsFor'] - $headToHead[$left]['pointsAgainst']),
                    -$headToHead[$left]['pointsFor'],
                    -($stats[$left]['pointsFor'] - $stats[$left]['pointsAgainst']),
                    -$stats[$left]['pointsFor'],
                    $tieBreakOrder[$left] ?? $left,
                    $left,
                ] <=> [
                    -$headToHead[$right]['wins'],
                    -($headToHead[$right]['pointsFor'] - $headToHead[$right]['pointsAgainst']),
                    -$headToHead[$right]['pointsFor'],
                    -($stats[$right]['pointsFor'] - $stats[$right]['pointsAgainst']),
                    -$stats[$right]['pointsFor'],
                    $tieBreakOrder[$right] ?? $right,
                    $right,
                ];
            });
            foreach ($bucket as $teamId) {
                $ordered[] = $teamId;
            }
        }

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
                'pointsDifference' => $row['pointsFor'] - $row['pointsAgainst'],
            ];
        }

        return $rows;
    }

    /**
     * @param array<int, array{played: int, wins: int, losses: int, pointsFor: int, pointsAgainst: int}> $stats
     */
    private function apply(array &$stats, int $teamId, int $scored, int $conceded): void
    {
        ++$stats[$teamId]['played'];
        $stats[$teamId]['pointsFor'] += $scored;
        $stats[$teamId]['pointsAgainst'] += $conceded;
        if ($scored > $conceded) {
            ++$stats[$teamId]['wins'];
        } else {
            ++$stats[$teamId]['losses'];
        }
    }

    /**
     * @param list<int> $teamIds
     * @param list<array{0: int, 1: int, 2: int, 3: int}> $matches
     * @return array<int, array{wins: int, pointsFor: int, pointsAgainst: int}>
     */
    private function headToHead(array $teamIds, array $matches): array
    {
        $inside = array_fill_keys($teamIds, true);
        $stats = [];
        foreach ($teamIds as $teamId) {
            $stats[$teamId] = ['wins' => 0, 'pointsFor' => 0, 'pointsAgainst' => 0];
        }
        foreach ($matches as [$home, $away, $homeScore, $awayScore]) {
            if (!isset($inside[$home], $inside[$away])) {
                continue;
            }
            $stats[$home]['pointsFor'] += $homeScore;
            $stats[$home]['pointsAgainst'] += $awayScore;
            $stats[$away]['pointsFor'] += $awayScore;
            $stats[$away]['pointsAgainst'] += $homeScore;
            if ($homeScore > $awayScore) {
                ++$stats[$home]['wins'];
            } else {
                ++$stats[$away]['wins'];
            }
        }

        return $stats;
    }
}
