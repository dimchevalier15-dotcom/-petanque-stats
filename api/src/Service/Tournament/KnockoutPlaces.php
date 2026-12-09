<?php

declare(strict_types=1);

namespace App\Service\Tournament;

final class KnockoutPlaces
{
    /**
     * @param list<int> $teamIds
     * @param list<list<array{winner: int, loser: int}>> $completedRounds chronological
     * @return array<int, int> team id to shared place, only for decided teams
     */
    public function places(array $teamIds, array $completedRounds): array
    {
        $alive = [];
        foreach ($teamIds as $teamId) {
            $alive[$teamId] = true;
        }
        $places = [];
        foreach ($completedRounds as $round) {
            $losers = [];
            foreach ($round as $match) {
                $losers[] = $match['loser'];
            }
            $position = count($alive) - count($losers) + 1;
            foreach ($losers as $loser) {
                $places[$loser] = $position;
                unset($alive[$loser]);
            }
        }
        if (count($alive) === 1) {
            $champion = array_key_first($alive);
            if (is_int($champion)) {
                $places[$champion] = 1;
            }
        }

        return $places;
    }
}
