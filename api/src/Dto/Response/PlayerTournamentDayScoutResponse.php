<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class PlayerTournamentDayScoutResponse
{
    /**
     * @param list<PlayerTournamentMatchResponse> $results
     * @param list<PlayerTournamentMatchResponse> $againstMe
     */
    public function __construct(
        public string $name,
        public array $results,
        public array $againstMe,
    ) {
    }
}
