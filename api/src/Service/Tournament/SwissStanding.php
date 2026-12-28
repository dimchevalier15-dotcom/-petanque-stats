<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Enum\SwissTieBreak;

final class SwissStanding
{
    /** A bye is scored as a 13-7 win. */
    private const BYE_POINTS_FOR = 13;
    private const BYE_POINTS_AGAINST = 7;

    /**
     * Buchholz is the sum of the wins of the opponents met, fine Buchholz the sum of their Buchholz,
     * then point-average and points scored when still tied. A bye has no opponent, so it adds nothing to Buchholz.
     *
     * @param list<int> $teamIds
     * @param list<array{0: int, 1: int, 2: int, 3: int}> $scoredMatches
     * @param list<int> $byeTeamIds
     * @return list<array{teamId: int, wins: int, played: int, losses: int, pointsFor: int, pointsAgainst: int, buchholz: int, fineBuchholz: int}>
     */
    public function rank(array $teamIds, array $scoredMatches, array $byeTeamIds, SwissTieBreak $tieBreak = SwissTieBreak::BUCHHOLZ): array
    {
        $wins = array_fill_keys($teamIds, 0);
        $played = $wins;
        $matchWins = $wins;
        $pointsFor = $wins;
        $pointsAgainst = $wins;
        $opponents = array_fill_keys($teamIds, []);
        foreach ($byeTeamIds as $teamId) {
            if (isset($wins[$teamId])) {
                ++$wins[$teamId];
                $pointsFor[$teamId] += self::BYE_POINTS_FOR;
                $pointsAgainst[$teamId] += self::BYE_POINTS_AGAINST;
            }
        }
        foreach ($scoredMatches as [$home, $away, $score1, $score2]) {
            if (!isset($wins[$home], $wins[$away])) {
                continue;
            }
            // 0-0 is a double loss: both teams played and neither wins. Other draws do not count.
            if ($score1 === $score2 && $score1 !== 0) {
                continue;
            }
            ++$played[$home];
            ++$played[$away];
            $opponents[$home][] = $away;
            $opponents[$away][] = $home;
            $pointsFor[$home] += $score1;
            $pointsAgainst[$home] += $score2;
            $pointsFor[$away] += $score2;
            $pointsAgainst[$away] += $score1;
            if ($score1 !== $score2) {
                $winner = $score1 > $score2 ? $home : $away;
                ++$wins[$winner];
                ++$matchWins[$winner];
            }
        }
        $buchholz = $this->opponentSums($opponents, $wins);
        $fineBuchholz = $this->opponentSums($opponents, $buchholz);
        $rows = [];
        foreach ($teamIds as $teamId) {
            $rows[] = [
                'teamId' => $teamId,
                'wins' => $wins[$teamId],
                'played' => $played[$teamId],
                'losses' => $played[$teamId] - $matchWins[$teamId],
                'pointsFor' => $pointsFor[$teamId],
                'pointsAgainst' => $pointsAgainst[$teamId],
                'buchholz' => $buchholz[$teamId],
                'fineBuchholz' => $fineBuchholz[$teamId],
            ];
        }
        usort($rows, fn (array $left, array $right): int => $this->criteria($right, $tieBreak) <=> $this->criteria($left, $tieBreak)
            ?: $left['teamId'] <=> $right['teamId']);

        return $rows;
    }

    /**
     * @param list<array{teamId: int, wins: int, pointsFor: int, pointsAgainst: int, buchholz: int, fineBuchholz: int}> $rows
     */
    public function cutoffTied(array $rows, int $qualifiers, SwissTieBreak $tieBreak = SwissTieBreak::BUCHHOLZ): bool
    {
        if ($qualifiers <= 0 || $qualifiers >= count($rows)) {
            return false;
        }

        return $this->criteria($rows[$qualifiers - 1], $tieBreak) === $this->criteria($rows[$qualifiers], $tieBreak);
    }

    /**
     * Orders the teams exactly tied around the last qualifying place by their tie-break matches.
     * A team that lost in an earlier tie-break round ranks below one that lost later or never lost.
     *
     * @param list<array{teamId: int, wins: int, played: int, losses: int, pointsFor: int, pointsAgainst: int, buchholz: int, fineBuchholz: int}> $rows
     * @param list<list<int>> $losersByRound losers of each tie-break round, in playing order
     * @return array{rows: list<array{teamId: int, wins: int, played: int, losses: int, pointsFor: int, pointsAgainst: int, buchholz: int, fineBuchholz: int}>, contenders: list<int>, places: int}
     *         contenders is empty once the places are settled
     */
    public function settle(array $rows, int $qualifiers, SwissTieBreak $tieBreak, array $losersByRound): array
    {
        if (!$this->cutoffTied($rows, $qualifiers, $tieBreak)) {
            return ['rows' => $rows, 'contenders' => [], 'places' => 0];
        }
        $cutoff = $this->criteria($rows[$qualifiers - 1], $tieBreak);
        $tied = array_filter($rows, fn (array $row): bool => $this->criteria($row, $tieBreak) === $cutoff);
        $start = (int) array_key_first($tied);
        $places = $qualifiers - $start;
        $eliminated = [];
        foreach ($losersByRound as $round => $losers) {
            foreach ($losers as $teamId) {
                $eliminated[$teamId] = $round;
            }
        }
        $block = array_values($tied);
        usort($block, static fn (array $left, array $right): int => ($eliminated[$right['teamId']] ?? PHP_INT_MAX) <=> ($eliminated[$left['teamId']] ?? PHP_INT_MAX));
        array_splice($rows, $start, count($block), $block);
        $contenders = [];
        foreach ($block as $row) {
            if (!isset($eliminated[$row['teamId']])) {
                $contenders[] = $row['teamId'];
            }
        }

        return ['rows' => $rows, 'contenders' => count($contenders) > $places ? $contenders : [], 'places' => $places];
    }

    /**
     * Only as many matches as needed: the last contenders play, the others wait.
     *
     * @param list<int> $contenders
     * @return array{pairs: list<array{0: int, 1: int}>, waiting: list<int>}
     */
    public function tieBreakRound(array $contenders, int $places): array
    {
        $matches = min(count($contenders) - $places, intdiv(count($contenders), 2));
        $playing = array_slice($contenders, -2 * $matches);
        $pairs = [];
        for ($index = 0; $index < $matches; ++$index) {
            $pairs[] = [$playing[$index], $playing[2 * $matches - 1 - $index]];
        }

        return ['pairs' => $pairs, 'waiting' => array_slice($contenders, 0, -2 * $matches)];
    }

    /**
     * @param array{wins: int, pointsFor: int, pointsAgainst: int, buchholz: int, fineBuchholz: int} $row
     * @return list<int> ranking criteria, most significant first, higher is better
     */
    private function criteria(array $row, SwissTieBreak $tieBreak): array
    {
        $pointAverage = $row['pointsFor'] - $row['pointsAgainst'];

        return match ($tieBreak) {
            SwissTieBreak::BUCHHOLZ => [$row['wins'], $row['buchholz'], $row['fineBuchholz'], $pointAverage, $row['pointsFor']],
            SwissTieBreak::POINT_AVERAGE => [$row['wins'], $pointAverage, $row['pointsFor']],
        };
    }

    /**
     * @param array<int, list<int>> $opponents
     * @param array<int, int> $values
     * @return array<int, int>
     */
    private function opponentSums(array $opponents, array $values): array
    {
        return array_map(
            static fn (array $met): int => array_sum(array_map(static fn (int $teamId): int => $values[$teamId], $met)),
            $opponents,
        );
    }
}
