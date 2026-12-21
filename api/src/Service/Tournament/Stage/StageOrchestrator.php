<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Dto\Response\TournamentRankingResponse;
use App\Entity\Tournament;
use App\Entity\TournamentStage;
use App\Enum\TournamentStageStatus;
use App\Enum\TournamentSystem;
use App\Repository\TournamentStageRepository;
use App\Repository\TournamentTeamRepository;
use App\Service\Tournament\TournamentRuleException;
use Doctrine\ORM\EntityManagerInterface;

final class StageOrchestrator
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TournamentStageRepository $stages,
        private TournamentTeamRepository $teams,
        private StageRegistry $registry,
        private StageRoster $roster,
    ) {
    }

    public function generateNext(Tournament $tournament): void
    {
        $stages = $this->stages->findForTournament($tournament);
        if ($stages === []) {
            throw new TournamentRuleException('invalid_stages', 'A tournament needs at least one stage.', 422);
        }
        $current = $this->current($stages);
        if ($current === null) {
            throw new TournamentRuleException('tournament_complete', 'Every stage is already complete.', 422);
        }
        $engine = $this->registry->for($current->getSystem());
        if ($current->getStatus() === TournamentStageStatus::PENDING) {
            $this->open($current, $stages);
            $engine->start($current);
            $current->setStatus(TournamentStageStatus::IN_PROGRESS);
            $this->entityManager->flush();
        } elseif (!$engine->isComplete($current)) {
            $engine->generateNext($current);
            $this->entityManager->flush();
        }
        if ($engine->isComplete($current)) {
            $current->setStatus(TournamentStageStatus::COMPLETED);
            $this->entityManager->flush();
            $next = $this->next($stages, $current);
            if ($next instanceof TournamentStage) {
                $this->open($next, $stages);
                $this->registry->for($next->getSystem())->start($next);
                $next->setStatus(TournamentStageStatus::IN_PROGRESS);
                $this->entityManager->flush();
            }
        }
    }

    public function isExhausted(Tournament $tournament): bool
    {
        $stages = $this->stages->findForTournament($tournament);
        if ($stages === []) {
            return false;
        }
        $last = $stages[array_key_last($stages)];
        if ($last->getStatus() === TournamentStageStatus::COMPLETED) {
            return true;
        }

        return $last->getStatus() !== TournamentStageStatus::PENDING
            && $this->registry->for($last->getSystem())->isComplete($last)
            && $this->next($stages, $last) === null;
    }

    public function ranking(Tournament $tournament): TournamentRankingResponse
    {
        $stages = $this->stages->findForTournament($tournament);
        if ($stages === []) {
            return new TournamentRankingResponse([], false);
        }
        $stage = $this->current($stages) ?? $stages[array_key_last($stages)];

        return $this->rankingFor($stage);
    }

    public function rankingFor(TournamentStage $stage): TournamentRankingResponse
    {
        return $this->registry->for($stage->getSystem())->ranking($stage);
    }

    /**
     * @param list<TournamentStage> $stages
     */
    private function current(array $stages): ?TournamentStage
    {
        foreach ($stages as $stage) {
            if ($stage->getStatus() !== TournamentStageStatus::COMPLETED) {
                return $stage;
            }
        }

        return null;
    }

    /**
     * @param list<TournamentStage> $stages
     */
    private function next(array $stages, TournamentStage $current): ?TournamentStage
    {
        foreach ($stages as $stage) {
            if ($stage->getPosition() === $current->getPosition() + 1) {
                return $stage;
            }
        }

        return null;
    }

    /**
     * @param list<TournamentStage> $stages
     */
    private function open(TournamentStage $stage, array $stages): void
    {
        if ($stage->getSystem()->usesIndividualRoster() && $stage->getSystem() === TournamentSystem::SUPER_MELEE) {
            return;
        }
        if ($stage->getSystem() === TournamentSystem::MELEE) {
            return;
        }
        if ($stage->getPosition() === 1) {
            if (count($this->teams->findForTournament($stage->getTournament())) < 2) {
                throw new TournamentRuleException('not_enough_teams', 'At least two teams are required.', 422);
            }
            $this->roster->seed($stage, $this->roster->openingField($stage));
            $this->entityManager->flush();

            return;
        }
        $previous = null;
        foreach ($stages as $candidate) {
            if ($candidate->getPosition() === $stage->getPosition() - 1) {
                $previous = $candidate;
            }
        }
        if (!$previous instanceof TournamentStage) {
            throw new TournamentRuleException('invalid_stages', 'The previous stage is missing.', 422);
        }
        $qualified = $this->registry->for($previous->getSystem())->qualified($previous);
        if (count($qualified) < 2) {
            throw new TournamentRuleException('not_enough_teams', 'At least two teams must qualify.', 422);
        }
        $this->roster->seed($stage, $qualified);
        $this->entityManager->flush();
    }
}
