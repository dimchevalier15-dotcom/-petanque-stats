<?php

declare(strict_types=1);

namespace App\Service\Tournament\Record;

use App\Dto\Response\PlayerTournamentHighlightBadgeResponse;
use App\Dto\Response\PlayerTournamentHighlightsResponse;

/** Scoreboard figures of the record, independent of pagination of the history. */
final class PlayerTournamentHighlightsCalculator
{
    private const RECENT_LIMIT = 10;

    /**
     * @param list<array{tournamentId: int, date: string, matchId: int, scoreFor: int, scoreAgainst: int, playoffRound: ?string, finished: bool}> $matches
     */
    public function summarize(array $matches): PlayerTournamentHighlightsResponse
    {
        usort(
            $matches,
            static fn (array $left, array $right): int
                => [$left['date'], $left['tournamentId'], $left['matchId']]
                <=> [$right['date'], $right['tournamentId'], $right['matchId']],
        );

        $fannyFor = 0;
        $fannyAgainst = 0;
        $thirteenWon = 0;
        $thirteenLost = 0;
        $closeWon = 0;
        $closeLost = 0;
        $wideWins = 0;
        $tightWins = 0;
        $honorableLosses = 0;
        $pointsFor = 0;
        $pointsAgainst = 0;
        $wins = 0;
        $winsAtThirteen = 0;
        $playoffWon = 0;
        $playoffLost = 0;
        $quarterWon = 0;
        $quarterLost = 0;
        $semiWon = 0;
        $semiLost = 0;
        $finalWon = 0;
        $finalLost = 0;
        $currentWin = 0;
        $currentLoss = 0;
        $longestWin = 0;
        $longestLoss = 0;
        $noFanny = 0;
        $longestNoFanny = 0;
        $byTournament = [];

        foreach ($matches as $match) {
            $for = $match['scoreFor'];
            $against = $match['scoreAgainst'];
            $pointsFor += $for;
            $pointsAgainst += $against;
            $won = $for > $against;
            $lost = $for < $against;
            $margin = abs($for - $against);
            $byTournament[$match['tournamentId']][] = $match;

            if ($for === 13 && $against === 0) {
                ++$fannyFor;
            }
            if ($for === 0 && $against === 13) {
                ++$fannyAgainst;
                $noFanny = 0;
            } else {
                ++$noFanny;
                $longestNoFanny = max($longestNoFanny, $noFanny);
            }

            if ($won && $for === 13 && $against === 12) {
                ++$thirteenWon;
            }
            if ($lost && $for === 12 && $against === 13) {
                ++$thirteenLost;
            }
            if ($margin > 0 && $margin <= 2) {
                $won ? ++$closeWon : ++$closeLost;
            }
            if ($won && $against <= 4) {
                ++$wideWins;
            }
            if ($won && $against >= 10) {
                ++$tightWins;
            }
            if ($lost && $for >= 11) {
                ++$honorableLosses;
            }
            if ($won) {
                ++$wins;
                if ($for === 13) {
                    ++$winsAtThirteen;
                }
                ++$currentWin;
                $currentLoss = 0;
                $longestWin = max($longestWin, $currentWin);
            } elseif ($lost) {
                ++$currentLoss;
                $currentWin = 0;
                $longestLoss = max($longestLoss, $currentLoss);
            } else {
                $currentWin = 0;
                $currentLoss = 0;
            }

            $round = $match['playoffRound'];
            if ($round !== null) {
                $won ? ++$playoffWon : ($lost ? ++$playoffLost : null);
            }
            if ($round === 'quarter') {
                $won ? ++$quarterWon : ($lost ? ++$quarterLost : null);
            }
            if ($round === 'semi') {
                $won ? ++$semiWon : ($lost ? ++$semiLost : null);
            }
            if ($round === 'final') {
                $won ? ++$finalWon : ($lost ? ++$finalLost : null);
            }
        }

        $unbeaten = 0;
        $dominant = 0;
        foreach ($byTournament as $rows) {
            // A running tournament can still be lost: it is not a feat yet.
            if (!$rows[0]['finished']) {
                continue;
            }
            $lostAny = false;
            $allDominant = $rows !== [];
            foreach ($rows as $row) {
                if ($row['scoreFor'] < $row['scoreAgainst']) {
                    $lostAny = true;
                    $allDominant = false;
                    break;
                }
                if ($row['scoreFor'] <= $row['scoreAgainst'] || $row['scoreAgainst'] > 7) {
                    $allDominant = false;
                }
            }
            if (!$lostAny && $rows !== []) {
                ++$unbeaten;
            }
            if ($allDominant) {
                ++$dominant;
            }
        }

        $played = count($matches);
        $currentKind = $currentWin > 0 ? 'won' : ($currentLoss > 0 ? 'lost' : null);
        $currentStreak = $currentWin > 0 ? $currentWin : $currentLoss;

        return new PlayerTournamentHighlightsResponse(
            $played,
            $fannyFor,
            $fannyAgainst,
            $thirteenWon,
            $thirteenLost,
            $this->rate($thirteenWon, $thirteenLost),
            $closeWon,
            $closeLost,
            $this->rate($closeWon, $closeLost),
            $wideWins,
            $tightWins,
            $honorableLosses,
            $played === 0 ? null : round($pointsFor / $played, 1),
            $played === 0 ? null : round($pointsAgainst / $played, 1),
            $pointsFor - $pointsAgainst,
            $currentStreak,
            $currentKind,
            $longestWin,
            $longestLoss,
            $longestNoFanny,
            $playoffWon,
            $playoffLost,
            $this->rate($playoffWon, $playoffLost),
            $quarterWon,
            $quarterLost,
            $this->rate($quarterWon, $quarterLost),
            $semiWon,
            $semiLost,
            $this->rate($semiWon, $semiLost),
            $finalWon,
            $finalLost,
            $this->rate($finalWon, $finalLost),
            $finalWon + $finalLost,
            $finalWon,
            $unbeaten,
            $dominant,
            $wins === 0 ? null : (int) round($winsAtThirteen / $wins * 100),
            $this->badges($fannyFor, $closeWon, $longestWin, $unbeaten),
            $wins,
            count(array_filter($matches, static fn (array $match): bool => $match['scoreFor'] < $match['scoreAgainst'])),
            array_map(
                static fn (array $match): array => ['scoreFor' => $match['scoreFor'], 'scoreAgainst' => $match['scoreAgainst']],
                array_slice($matches, -self::RECENT_LIMIT),
            ),
        );
    }

    private function rate(int $won, int $lost): ?int
    {
        $played = $won + $lost;

        return $played === 0 ? null : (int) round($won / $played * 100);
    }

    /**
     * @return list<PlayerTournamentHighlightBadgeResponse>
     */
    private function badges(int $fannyFor, int $closeWon, int $longestWin, int $unbeaten): array
    {
        return [
            $this->badge('first_fanny', $fannyFor, 1),
            $this->badge('ten_fannies', $fannyFor, 10),
            $this->badge('ten_close_wins', $closeWon, 10),
            $this->badge('five_win_streak', $longestWin, 5),
            $this->badge('unbeaten_tournament', $unbeaten, 1),
        ];
    }

    private function badge(string $id, int $current, int $target): PlayerTournamentHighlightBadgeResponse
    {
        return new PlayerTournamentHighlightBadgeResponse($id, $current >= $target, min($current, $target), $target);
    }
}
