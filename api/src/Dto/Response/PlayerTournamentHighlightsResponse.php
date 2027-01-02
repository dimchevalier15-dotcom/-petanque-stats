<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class PlayerTournamentHighlightsResponse
{
    /**
     * @param list<PlayerTournamentHighlightBadgeResponse> $badges
     * @param list<array{scoreFor: int, scoreAgainst: int}> $recentResults oldest first
     */
    public function __construct(
        public int $matches,
        public int $fannyFor,
        public int $fannyAgainst,
        public int $thirteenTwelveWon,
        public int $thirteenTwelveLost,
        public ?int $thirteenTwelveWinRate,
        public int $closeWon,
        public int $closeLost,
        public ?int $closeWinRate,
        public int $wideWins,
        public int $tightWins,
        public int $honorableLosses,
        public ?float $avgPointsFor,
        public ?float $avgPointsAgainst,
        public int $pointDiff,
        public int $currentStreak,
        public ?string $currentStreakKind,
        public int $longestWinStreak,
        public int $longestLossStreak,
        public int $longestNoFannyAgainstStreak,
        public int $playoffWon,
        public int $playoffLost,
        public ?int $playoffWinRate,
        public int $quarterWon,
        public int $quarterLost,
        public ?int $quarterWinRate,
        public int $semiWon,
        public int $semiLost,
        public ?int $semiWinRate,
        public int $finalWon,
        public int $finalLost,
        public ?int $finalWinRate,
        public int $finalsPlayed,
        public int $finalsWon,
        public int $unbeatenTournaments,
        public int $dominantTournaments,
        public ?int $wonAtThirteenRate,
        public array $badges,
        public int $won,
        public int $lost,
        public array $recentResults,
    ) {
    }
}