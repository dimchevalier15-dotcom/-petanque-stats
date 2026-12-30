<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class PlayerTournamentDayHeadToHeadResponse
{
    public function __construct(
        public int $won,
        public int $lost,
    ) {
    }
}
