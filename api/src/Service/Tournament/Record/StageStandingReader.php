<?php

declare(strict_types=1);

namespace App\Service\Tournament\Record;

use App\Entity\TournamentStage;
use App\Service\Tournament\Stage\PlacingStageEngine;
use App\Service\Tournament\Stage\StageRegistry;
use App\Service\Tournament\Stage\StageRoster;

final class StageStandingReader
{
    public function __construct(
        private StageRegistry $registry,
        private StageRoster $roster,
    ) {
    }

    public function read(TournamentStage $stage): StageStanding
    {
        $teamIds = $this->roster->seededIds($stage);
        $engine = $this->registry->for($stage->getSystem());
        if ($engine instanceof PlacingStageEngine) {
            return new StageStanding($teamIds, $engine->places($stage), true);
        }
        $ranking = $engine->ranking($stage);
        $ranks = [];
        if ($ranking->groups === []) {
            foreach ($ranking->rows as $row) {
                $ranks[$row->teamId] = $row->position;
            }

            return new StageStanding($teamIds, $ranks, false);
        }
        $poolSizeByTeam = [];
        foreach ($ranking->groups as $group) {
            $poolSize = count($group->rows);
            foreach ($group->rows as $row) {
                $ranks[$row->teamId] = $row->position;
                $poolSizeByTeam[$row->teamId] = $poolSize;
            }
        }

        return new StageStanding($teamIds, $ranks, false, count($ranking->groups) > 1, $poolSizeByTeam);
    }
}
