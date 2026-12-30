<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Dto\Response\PlayerTournamentDayResponse;
use App\Dto\Response\PlayerTournamentDaySummaryResponse;
use App\Entity\Player;
use App\Entity\Tournament;
use App\Entity\User;
use App\Repository\PlayerRepository;
use App\Repository\TournamentRepository;

/** Tournaments the signed-in player is due to play today, and one day's live picture. */
final class PlayerTournamentDayService
{
    public function __construct(
        private PlayerRepository $players,
        private TournamentRepository $tournaments,
        private TournamentParticipationService $participation,
        private TournamentContext $context,
        private TournamentViewFactory $views,
        private TournamentDayWindow $window,
        private PlayerTournamentDayPicture $picture,
    ) {
    }

    /**
     * @return list<PlayerTournamentDaySummaryResponse>
     */
    public function todayFor(User $user): array
    {
        $player = $this->players->findOneByUser($user);
        if (!$player instanceof Player) {
            return [];
        }
        $summaries = [];
        foreach ($this->eligible($player) as $tournament) {
            $summaries[] = new PlayerTournamentDaySummaryResponse(
                (int) $tournament->getId(),
                $tournament->getName(),
                $tournament->getStatus()->value,
            );
        }
        usort(
            $summaries,
            static fn (PlayerTournamentDaySummaryResponse $left, PlayerTournamentDaySummaryResponse $right): int
                => $left->name <=> $right->name ?: $left->id <=> $right->id,
        );

        return $summaries;
    }

    public function dayFor(User $user, int $tournamentId): ?PlayerTournamentDayResponse
    {
        $player = $this->players->findOneByUser($user);
        if (!$player instanceof Player) {
            return null;
        }
        $tournament = $this->context->requireTournament($tournamentId);
        if (!$this->isEligible($tournament, $player)) {
            return null;
        }

        return $this->picture->build($this->views->detail($user, $tournament), $tournament, $player, $user);
    }

    /**
     * @return list<Tournament>
     */
    private function eligible(Player $player): array
    {
        $tournaments = [];
        foreach ($this->tournaments->findForPlayer($player) as $tournament) {
            if ($this->isEligible($tournament, $player)) {
                $tournaments[] = $tournament;
            }
        }

        return $tournaments;
    }

    private function isEligible(Tournament $tournament, Player $player): bool
    {
        return $this->participation->countedFor($tournament, $player) === true
            && $this->window->includes($tournament, $this->window->today());
    }
}
