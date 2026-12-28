<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Entity\Tournament;
use App\Entity\TournamentDay;
use App\Enum\TournamentStatus;
use App\Repository\TournamentDayRepository;
use App\Repository\TournamentStageRepository;

/**
 * Only the last generated round of a stage may be removed, and only while no later stage has started.
 */
final class TournamentDayDeletionPolicy
{
    public function __construct(
        private TournamentDayRepository $days,
        private TournamentStageRepository $stages,
    ) {
    }

    public function canDelete(Tournament $tournament, TournamentDay $day): bool
    {
        if ($tournament->getStatus() === TournamentStatus::FINISHED) {
            return false;
        }
        $stage = $day->getStage();
        $stageId = (int) $stage->getId();
        $stagePosition = $stage->getPosition();
        $dayNumber = $day->getNumber();

        foreach ($this->days->findForTournament($tournament) as $other) {
            if ((int) $other->getStage()->getId() !== $stageId) {
                continue;
            }
            if ($other->getNumber() > $dayNumber) {
                return false;
            }
        }

        foreach ($this->stages->findForTournament($tournament) as $laterStage) {
            if ($laterStage->getPosition() <= $stagePosition) {
                continue;
            }
            foreach ($this->days->findForTournament($tournament) as $other) {
                if ((int) $other->getStage()->getId() === (int) $laterStage->getId()) {
                    return false;
                }
            }
        }

        return true;
    }
}