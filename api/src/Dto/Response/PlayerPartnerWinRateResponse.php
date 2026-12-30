<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class PlayerPartnerWinRateResponse
{
    public function __construct(
        public TournamentTeamPlayerResponse $player,
        public int $won,
        public int $lost,
        public int $winRate,
    ) {
    }
}
