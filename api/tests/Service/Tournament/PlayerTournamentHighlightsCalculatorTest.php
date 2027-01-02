<?php

declare(strict_types=1);

namespace App\Tests\Service\Tournament;

use App\Service\Tournament\Record\PlayerTournamentHighlightsCalculator;
use PHPUnit\Framework\TestCase;

final class PlayerTournamentHighlightsCalculatorTest extends TestCase
{
    public function testFannyCloseMatchesAndStreaks(): void
    {
        $summary = (new PlayerTournamentHighlightsCalculator())->summarize([
            $this->match(1, '2026-01-01', 1, 13, 0),
            $this->match(1, '2026-01-01', 2, 13, 12),
            $this->match(2, '2026-02-01', 3, 11, 13, 'final'),
            $this->match(2, '2026-02-01', 4, 0, 13),
        ]);

        self::assertSame(4, $summary->matches);
        self::assertSame(1, $summary->fannyFor);
        self::assertSame(1, $summary->fannyAgainst);
        self::assertSame(1, $summary->thirteenTwelveWon);
        self::assertSame(0, $summary->thirteenTwelveLost);
        self::assertSame(100, $summary->thirteenTwelveWinRate);
        self::assertSame(1, $summary->closeWon);
        self::assertSame(1, $summary->closeLost);
        self::assertSame(50, $summary->closeWinRate);
        self::assertSame(1, $summary->wideWins);
        self::assertSame(1, $summary->tightWins);
        self::assertSame(1, $summary->honorableLosses);
        self::assertSame(2, $summary->longestWinStreak);
        self::assertSame(2, $summary->longestLossStreak);
        self::assertSame('lost', $summary->currentStreakKind);
        self::assertSame(2, $summary->currentStreak);
        self::assertSame(1, $summary->finalsPlayed);
        self::assertSame(0, $summary->finalsWon);
        self::assertSame(1, $summary->unbeatenTournaments);
        self::assertTrue($summary->badges[0]->unlocked);
        self::assertFalse($summary->badges[1]->unlocked);
        self::assertSame(1, $summary->badges[1]->current);
        self::assertSame(10, $summary->badges[1]->target);
        self::assertSame(2, $summary->won);
        self::assertSame(2, $summary->lost);
        self::assertSame(['scoreFor' => 0, 'scoreAgainst' => 13], $summary->recentResults[3]);
    }

    public function testARunningTournamentIsNotAFeatYet(): void
    {
        $summary = (new PlayerTournamentHighlightsCalculator())->summarize([
            $this->match(1, '2026-01-01', 1, 13, 2, finished: false),
        ]);

        self::assertSame(0, $summary->unbeatenTournaments);
        self::assertSame(0, $summary->dominantTournaments);
    }

    public function testEmptyRecordHasNoRates(): void
    {
        $summary = (new PlayerTournamentHighlightsCalculator())->summarize([]);

        self::assertSame(0, $summary->matches);
        self::assertNull($summary->thirteenTwelveWinRate);
        self::assertNull($summary->avgPointsFor);
        self::assertNull($summary->currentStreakKind);
    }

    /**
     * @return array{tournamentId: int, date: string, matchId: int, scoreFor: int, scoreAgainst: int, playoffRound: ?string, finished: bool}
     */
    private function match(
        int $tournamentId,
        string $date,
        int $matchId,
        int $scoreFor,
        int $scoreAgainst,
        ?string $playoffRound = null,
        bool $finished = true,
    ): array {
        return [
            'tournamentId' => $tournamentId,
            'date' => $date,
            'matchId' => $matchId,
            'scoreFor' => $scoreFor,
            'scoreAgainst' => $scoreAgainst,
            'playoffRound' => $playoffRound,
            'finished' => $finished,
        ];
    }
}