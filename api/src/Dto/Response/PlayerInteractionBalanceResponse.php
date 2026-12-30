<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class PlayerInteractionBalanceResponse
{
    public function __construct(
        public TournamentTeamPlayerResponse $player,
        public int $won,
        public int $lost,
    ) {
    }
}
