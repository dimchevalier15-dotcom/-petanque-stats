<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Entity\Tournament;
use App\Service\Tournament\Stage\StageOrchestrator;

final class TournamentRoundCompletion
{
    public function __construct(
        private StageOrchestrator $orchestrator,
    ) {
    }

    public function isExhausted(Tournament $tournament): bool
    {
        return $this->orchestrator->isExhausted($tournament);
    }
}
