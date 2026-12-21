<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Dto\Response\TournamentRankingResponse;
use App\Dto\Response\TournamentStandingResponse;
use App\Entity\TournamentStage;
use App\Enum\TournamentSystem;
use App\Service\Tournament\SuperMeleeSchedule;
use App\Service\Tournament\SuperMeleeStandings;
use App\Service\Tournament\TournamentRuleException;

final class SuperMeleeStageEngine implements StageEngine
{
    public function __construct(
        private SuperMeleeSchedule $schedule,
        private SuperMeleeStandings $standings,
    ) {
    }

    public function supports(TournamentSystem $system): bool
    {
        return $system === TournamentSystem::SUPER_MELEE;
    }

    public function start(TournamentStage $stage): void
    {
        $this->generateNext($stage);
    }

    public function generateNext(TournamentStage $stage): void
    {
        $this->schedule->generate($stage);
    }

    public function isComplete(TournamentStage $stage): bool
    {
        return $this->schedule->isExhausted($stage);
    }

    public function ranking(TournamentStage $stage): TournamentRankingResponse
    {
        $rows = [];
        foreach ($this->standings->rank($stage->getTournament()) as $standing) {
            $rows[] = new TournamentStandingResponse(
                $standing->position,
                $standing->teamId,
                $standing->teamName,
                $standing->played,
                $standing->wins,
                $standing->draws,
                $standing->losses,
                $standing->points,
                $standing->pointsFor,
                $standing->pointsAgainst,
                $standing->pointsDifference,
                $standing->tieUnresolved,
                false,
            );
        }

        return new TournamentRankingResponse($rows, false);
    }

    public function qualified(TournamentStage $stage): array
    {
        throw new TournamentRuleException('invalid_stages', 'Super Mêlée stays alone.', 422);
    }
}
