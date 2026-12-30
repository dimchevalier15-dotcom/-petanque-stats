<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class PlayerTournamentDayStandingResponse
{
    public function __construct(
        public int $position,
        public int $played,
        public int $wins,
    ) {
    }
}
