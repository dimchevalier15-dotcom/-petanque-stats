<?php

declare(strict_types=1);

namespace App\Service\Tournament\Record;

use App\Dto\Response\PlayerTournamentHighlightsResponse;
use App\Entity\Player;
use App\Entity\User;
use App\Repository\PlayerRepository;

/** Computed only when the Faits tab is opened. */
final class PlayerTournamentHighlightsService
{
    public function __construct(
        private PlayerRepository $players,
        private PlayerTournamentHighlightsLoader $loader,
        private PlayerTournamentHighlightsCalculator $calculator,
    ) {
    }

    public function highlightsFor(
        int $playerId,
        User $viewer,
        PlayerTournamentInteractionsFilter $filter,
    ): ?PlayerTournamentHighlightsResponse {
        unset($viewer);
        $player = $this->players->find($playerId);
        if (!$player instanceof Player) {
            return null;
        }
        return $this->calculator->summarize($this->loader->matchesFor($player, $filter));
    }
}