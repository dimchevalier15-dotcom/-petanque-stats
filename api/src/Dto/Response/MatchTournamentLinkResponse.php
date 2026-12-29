<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class MatchTournamentLinkResponse
{
    public function __construct(
        public int $tournamentId,
        public int $matchId,
        public string $tournamentName,
        public bool $canOpen,
    ) {
    }
}
