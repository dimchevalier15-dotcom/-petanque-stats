<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class PlayerTournamentRecordResponse
{
    /**
     * @param list<PlayerTournamentEntryResponse> $tournaments most recent first
     */
    public function __construct(
        public PlayerItem $player,
        public array $tournaments,
    ) {
    }
}
