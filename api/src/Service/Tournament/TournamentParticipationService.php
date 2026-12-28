<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Entity\Player;
use App\Entity\Tournament;
use App\Entity\User;
use App\Repository\PlayerRepository;
use App\Repository\TournamentMeleeEntryRepository;
use App\Repository\TournamentTeamPlayerRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * A linked player confirms or denies having played a tournament.
 * Denying only removes the tournament from that player's record; the tournament itself is untouched.
 */
final class TournamentParticipationService
{
    public function __construct(
        private PlayerRepository $players,
        private TournamentTeamPlayerRepository $teamPlayers,
        private TournamentMeleeEntryRepository $meleeEntries,
        private TournamentContext $context,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function setCounted(User $user, int $tournamentId, bool $counted): void
    {
        $tournament = $this->context->requireMember($user, $tournamentId);
        $player = $this->players->findOneByUser($user);
        if (!$player instanceof Player || !$this->apply($tournament, $player, $counted)) {
            throw new TournamentAccessException();
        }
        $this->entityManager->flush();
    }

    /** Null when the player does not take part in this tournament. */
    public function countedFor(Tournament $tournament, Player $player): ?bool
    {
        $membership = $this->teamPlayers->findOneByTournamentAndPlayer($tournament, $player);
        if ($membership !== null) {
            return $membership->isCounted();
        }

        return $this->meleeEntries->findOneByTournamentAndPlayer($tournament, $player)?->isCounted();
    }

    public function countedForUser(Tournament $tournament, User $user): ?bool
    {
        $player = $this->players->findOneByUser($user);

        return $player instanceof Player ? $this->countedFor($tournament, $player) : null;
    }

    private function apply(Tournament $tournament, Player $player, bool $counted): bool
    {
        $membership = $this->teamPlayers->findOneByTournamentAndPlayer($tournament, $player);
        if ($membership !== null) {
            $membership->setCounted($counted);

            return true;
        }
        $entry = $this->meleeEntries->findOneByTournamentAndPlayer($tournament, $player);
        if ($entry !== null) {
            $entry->setCounted($counted);

            return true;
        }

        return false;
    }
}
