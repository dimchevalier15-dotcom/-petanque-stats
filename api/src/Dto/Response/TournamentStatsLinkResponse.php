<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class TournamentStatsLinkResponse
{
    public function __construct(
        public int $matchId,
        /** Null when the viewer may not open the statistics. */
        public ?int $gameId,
        public bool $canUnlink,
    ) {
    }
}
