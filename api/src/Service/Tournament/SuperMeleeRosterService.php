<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Dto\Request\AddTournamentTeamPlayerRequest;
use App\Dto\Response\TournamentDetailResponse;
use App\Entity\Player;
use App\Entity\Tournament;
use App\Entity\TournamentMeleeEntry;
use App\Entity\TournamentStage;
use App\Entity\User;
use App\Enum\TournamentStatus;
use App\Enum\TournamentSystem;
use App\Repository\PlayerRepository;
use App\Repository\TournamentStageRepository;
use App\Repository\TournamentDayRepository;
use App\Repository\TournamentMeleeAssignmentRepository;
use App\Repository\TournamentMeleeEntryRepository;
use Doctrine\ORM\EntityManagerInterface;

final class SuperMeleeRosterService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TournamentContext $context,
        private TournamentViewFactory $views,
        private PlayerRepository $players,
        private TournamentDayRepository $days,
        private TournamentMeleeEntryRepository $entries,
        private TournamentMeleeAssignmentRepository $assignments,
        private TournamentStageRepository $stages,
        private SuperMeleeSchedule $schedule,
    ) {
    }

    public function addPlayer(User $actor, int $tournamentId, AddTournamentTeamPlayerRequest $input): TournamentDetailResponse
    {
        [$tournament, $stage] = $this->requireMelee($actor, $tournamentId);
        $this->assertRosterOpen($tournament, $stage, null);
        $player = $this->requirePlayer($input->playerId);
        $entry = $this->entries->findOneByTournamentAndPlayer($tournament, $player);
        if ($entry !== null && !$entry->isWithdrawn()) {
            throw new TournamentRuleException('melee_player_exists', 'This player is already registered.', 409);
        }
        if ($entry !== null) {
            $entry->restore();
        } else {
            $this->entityManager->persist(new TournamentMeleeEntry($tournament, $player));
        }
        $this->entityManager->flush();

        return $this->views->detail($actor, $tournament);
    }

    public function removePlayer(User $actor, int $tournamentId, int $playerId): TournamentDetailResponse
    {
        [$tournament, $stage] = $this->requireMelee($actor, $tournamentId);
        $player = $this->requirePlayer($playerId);
        $entry = $this->entries->findOneByTournamentAndPlayer($tournament, $player);
        if ($entry === null || $entry->isWithdrawn()) {
            throw new TournamentRuleException('player_not_found', 'This player is not registered.', 404);
        }
        $this->assertRosterOpen($tournament, $stage, $player);
        if ($stage->getSystem() === TournamentSystem::SUPER_MELEE) {
            $entry->withdraw();
        } else {
            $this->entityManager->remove($entry);
        }
        $this->entityManager->flush();

        return $this->views->detail($actor, $tournament);
    }

    /**
     * @return array{0: Tournament, 1: TournamentStage}
     */
    private function requireMelee(User $actor, int $tournamentId): array
    {
        $tournament = $this->context->requireAdmin($actor, $tournamentId);
        $first = $this->stages->first($tournament);
        if ($first === null || !$first->getSystem()->usesIndividualRoster()) {
            throw new TournamentRuleException('format_not_ready', 'This action belongs to an individual roster.', 422);
        }

        return [$tournament, $first];
    }

    private function assertRosterOpen(Tournament $tournament, TournamentStage $stage, ?Player $player): void
    {
        if ($tournament->getStatus() === TournamentStatus::FINISHED) {
            throw new TournamentRuleException('melee_roster_locked', 'Players are fixed once the tournament is finished.', 409);
        }
        if ($stage->getSystem() === TournamentSystem::SUPER_MELEE) {
            if (!$this->schedule->lastRoundIsScored($tournament)) {
                throw new TournamentRuleException('melee_round_open', 'Score every match of the current round before changing the player list.', 422);
            }

            return;
        }
        $played = $player instanceof Player && $this->assignments->playerHasAssignment($tournament, $player);
        if ($played || $this->days->countForTournament($tournament) > 0) {
            throw new TournamentRuleException('melee_roster_locked', 'Players are fixed once the first round is generated.', 409);
        }
    }

    private function requirePlayer(int $playerId): Player
    {
        $player = $this->players->find($playerId);
        if (!$player instanceof Player) {
            throw new TournamentRuleException('player_not_found', 'Player not found.', 422);
        }

        return $player;
    }
}
