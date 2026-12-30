<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class PlayerTournamentDaySummaryResponse
{
    public function __construct(
        public int $id,
        public string $name,
        public string $status,
    ) {
    }
}
