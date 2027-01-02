<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class PlayerTournamentHighlightBadgeResponse
{
    public function __construct(
        public string $id,
        public bool $unlocked,
        public int $current,
        public int $target,
    ) {
    }
}