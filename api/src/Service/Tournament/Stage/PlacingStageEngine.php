<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Entity\TournamentStage;

/**
 * Elimination stage: teams knocked out in the same round share a place,
 * which the position in the ranking table cannot express.
 */
interface PlacingStageEngine extends StageEngine
{
    /**
     * @return array<int, int> team id to final place in the stage, only for decided teams
     */
    public function places(TournamentStage $stage): array;
}
