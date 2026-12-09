<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Enum\TournamentPlayoffRound;

final class PlayoffSeeding
{
    /**
     * @param list<int> $rankedTeamIds best rank first, count must be a power of two
     * @return list<array{0: int, 1: int}>
     */
    public function pairs(array $rankedTeamIds): array
    {
        $count = count($rankedTeamIds);
        $seeds = $this->seedOrder($count);
        $pairs = [];
        for ($index = 0; $index < $count; $index += 2) {
            $pairs[] = [
                $rankedTeamIds[$seeds[$index] - 1],
                $rankedTeamIds[$seeds[$index + 1] - 1],
            ];
        }

        return $pairs;
    }

    public function roundName(int $pairCount): ?TournamentPlayoffRound
    {
        return match ($pairCount) {
            1 => TournamentPlayoffRound::FINAL,
            2 => TournamentPlayoffRound::SEMI,
            4 => TournamentPlayoffRound::QUARTER,
            8 => TournamentPlayoffRound::ROUND_OF_16,
            16 => TournamentPlayoffRound::ROUND_OF_32,
            default => null,
        };
    }

    /**
     * @return list<int> 1-based seeds in bracket order
     */
    public function seedOrder(int $size): array
    {
        if ($size === 1) {
            return [1];
        }
        $half = $this->seedOrder(intdiv($size, 2));
        $order = [];
        foreach ($half as $seed) {
            $order[] = $seed;
            $order[] = $size + 1 - $seed;
        }

        return $order;
    }
}
