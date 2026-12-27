<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class TournamentResultResponse
{
    public function __construct(
        public string $level,
        public ?int $place,
        public ?int $poolPlace,
    ) {
    }
}
