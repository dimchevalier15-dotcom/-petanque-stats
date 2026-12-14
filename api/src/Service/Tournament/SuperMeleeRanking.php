<?php

declare(strict_types=1);

namespace App\Service\Tournament;

/**
 * Individual Super Mêlée standings.
 *
 * Order: wins, point average, points scored. Exact ties stay on the same place.
 * Player id only stabilises the display inside a tie.
 */
final class SuperMeleeRanking
{
    /**
     * @param list<array{id: int, name: string}> $players
     * @param list<array{home: list<int>, away: list<int>, score1: int, score2: int}> $matches
     * @return list<TournamentStanding>
     */
    public function rank(array $players, array $matches): array
    {
        /** @var array<int, array{id: int, name: string, wins: int, losses: int, pointsFor: int, pointsAgainst: int}> $rows */
        $rows = [];
        foreach ($players as $player) {
            $rows[$player['id']] = [
                'id' => $player['id'],
                'name' => $player['name'],
                'wins' => 0,
                'losses' => 0,
                'pointsFor' => 0,
                'pointsAgainst' => 0,
            ];
        }
        foreach ($matches as $match) {
            if ($match['score1'] === $match['score2']) {
                continue;
            }
            $homeWins = $match['score1'] > $match['score2'];
            $this->applySide($rows, $match['home'], $match['score1'], $match['score2'], $homeWins);
            $this->applySide($rows, $match['away'], $match['score2'], $match['score1'], !$homeWins);
        }
        $ordered = array_values($rows);
        usort($ordered, static function (array $left, array $right): int {
            $leftDiff = $left['pointsFor'] - $left['pointsAgainst'];
            $rightDiff = $right['pointsFor'] - $right['pointsAgainst'];

            return [$right['wins'], $rightDiff, $right['pointsFor'], $left['id']]
                <=> [$left['wins'], $leftDiff, $left['pointsFor'], $right['id']];
        });

        return $this->places($ordered);
    }

    /**
     * @param array<int, array{id: int, name: string, wins: int, losses: int, pointsFor: int, pointsAgainst: int}> $rows
     * @param list<int> $playerIds
     */
    private function applySide(array &$rows, array $playerIds, int $scored, int $conceded, bool $won): void
    {
        foreach ($playerIds as $playerId) {
            if (!isset($rows[$playerId])) {
                continue;
            }
            $rows[$playerId]['pointsFor'] += $scored;
            $rows[$playerId]['pointsAgainst'] += $conceded;
            if ($won) {
                ++$rows[$playerId]['wins'];
            } else {
                ++$rows[$playerId]['losses'];
            }
        }
    }

    /**
     * @param list<array{id: int, name: string, wins: int, losses: int, pointsFor: int, pointsAgainst: int}> $ordered
     * @return list<TournamentStanding>
     */
    private function places(array $ordered): array
    {
        $standings = [];
        $position = 1;
        $index = 0;
        $count = count($ordered);
        while ($index < $count) {
            $end = $index + 1;
            while ($end < $count && $this->samePlace($ordered[$index], $ordered[$end])) {
                ++$end;
            }
            for ($cursor = $index; $cursor < $end; ++$cursor) {
                $row = $ordered[$cursor];
                $difference = $row['pointsFor'] - $row['pointsAgainst'];
                $standings[] = new TournamentStanding(
                    $position,
                    $row['id'],
                    $row['name'],
                    $row['wins'] + $row['losses'],
                    $row['wins'],
                    0,
                    $row['losses'],
                    0,
                    $row['pointsFor'],
                    $row['pointsAgainst'],
                    $difference,
                    false,
                );
            }
            $position += $end - $index;
            $index = $end;
        }

        return $standings;
    }

    /**
     * @param array{wins: int, pointsFor: int, pointsAgainst: int} $left
     * @param array{wins: int, pointsFor: int, pointsAgainst: int} $right
     */
    private function samePlace(array $left, array $right): bool
    {
        return $left['wins'] === $right['wins']
            && ($left['pointsFor'] - $left['pointsAgainst']) === ($right['pointsFor'] - $right['pointsAgainst'])
            && $left['pointsFor'] === $right['pointsFor'];
    }
}
