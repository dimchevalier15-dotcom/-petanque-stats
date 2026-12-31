<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class TournamentSearchResponse
{
    public function __construct(
        public int $id,
        public string $name,
    ) {
    }
}