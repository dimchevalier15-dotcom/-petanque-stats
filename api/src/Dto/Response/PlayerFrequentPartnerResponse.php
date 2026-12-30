<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class PlayerFrequentPartnerResponse
{
    public function __construct(
        public TournamentTeamPlayerResponse $player,
        public int $tournaments,
        public int $wins,
        public int $podiums,
        public int $quarters,
        public int $roundsOf16,
        public int $won,
        public int $lost,
    ) {
    }
}
