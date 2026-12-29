<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class TournamentStatsPrefillResponse
{
    public function __construct(
        public int $tournamentId,
        public int $matchId,
        public string $tournamentName,
        public int $laneNumber,
        public TournamentStatsSideResponse $teamA,
        public TournamentStatsSideResponse $teamB,
        /** Team A = tournament side 1. Current live score before ball-by-ball tracking. */
        public int $openingScoreA = 0,
        public int $openingScoreB = 0,
    ) {
    }
}
