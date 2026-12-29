<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class TournamentStatsSideResponse
{
    /**
     * @param list<TournamentTeamPlayerResponse> $players
     */
    public function __construct(
        public ?string $name,
        public array $players,
    ) {
    }
}
