<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class TournamentStageResponse
{
    /**
     * @param array<string, mixed> $settings
     */
    public function __construct(
        public int $id,
        public int $position,
        public string $system,
        public string $status,
        public array $settings,
        public TournamentRankingResponse $ranking,
    ) {
    }
}
