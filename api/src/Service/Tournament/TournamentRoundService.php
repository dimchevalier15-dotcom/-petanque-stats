<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Dto\Response\TournamentDetailResponse;
use App\Entity\User;
use App\Enum\TournamentStatus;
use App\Repository\TournamentRepository;
use App\Service\Tournament\Stage\StageOrchestrator;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final class TournamentRoundService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TournamentContext $context,
        private TournamentViewFactory $views,
        private TournamentRepository $tournaments,
        private StageOrchestrator $orchestrator,
        private TournamentRoundCompletion $completion,
        private TournamentScheduleService $schedule,
    ) {
    }

    public function finish(User $user, int $tournamentId): TournamentDetailResponse
    {
        return $this->entityManager->wrapInTransaction(function () use ($user, $tournamentId): TournamentDetailResponse {
            $tournament = $this->context->requireAdmin($user, $tournamentId);
            if ($tournament->getStatus() === TournamentStatus::FINISHED) {
                return $this->views->detail($user, $tournament);
            }
            if (!$this->completion->isExhausted($tournament)) {
                throw new TournamentRuleException('tournament_not_complete', 'The next round can still be generated.', 422);
            }
            $this->schedule->closeEveryRound($tournament);
            $tournament->setStatus(TournamentStatus::FINISHED);
            $this->entityManager->flush();

            return $this->views->detail($user, $tournament);
        });
    }

    public function generateNext(User $user, int $tournamentId): TournamentDetailResponse
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($user, $tournamentId): TournamentDetailResponse {
                $tournament = $this->context->requireAdmin($user, $tournamentId);
                $this->tournaments->lockById((int) $tournament->getId());
                $this->orchestrator->generateNext($tournament);
                if ($tournament->getStatus() === TournamentStatus::UPCOMING) {
                    $tournament->setStatus(TournamentStatus::IN_PROGRESS);
                }
                $this->entityManager->flush();

                return $this->views->detail($user, $tournament);
            });
        } catch (UniqueConstraintViolationException) {
            throw new TournamentRuleException('conflict', 'This round duplicates matches that are already planned. Nothing was saved.', 409);
        } catch (PairingImpossibleException) {
            throw new TournamentRuleException('pairing_impossible', 'No pairing avoids a rematch. Nothing was generated.', 422);
        }
    }
}
