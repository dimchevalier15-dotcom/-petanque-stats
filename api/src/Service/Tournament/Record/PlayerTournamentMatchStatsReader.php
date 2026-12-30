<?php

declare(strict_types=1);

namespace App\Service\Tournament\Record;

use App\Entity\Game;
use App\Entity\User;
use App\Repository\GameBallRepository;
use App\Repository\GameRepository;
use App\Security\Voter\GameVoter;
use App\Service\MatchSuccessRateCalculator;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Stats of the tracked match linked to a tournament match, for one player.
 * Hidden when the viewer may not open that tracked match.
 */
final class PlayerTournamentMatchStatsReader
{
    public function __construct(
        private GameRepository $games,
        private GameBallRepository $balls,
        private MatchSuccessRateCalculator $successRate,
        private AuthorizationCheckerInterface $authorization,
    ) {
    }

    /**
     * @param list<int> $matchIds
     * @return array<int, array{gameId: int, shootingRate: ?float, pointingRate: ?float}>
     */
    public function forViewer(array $matchIds, int $playerId): array
    {
        $visible = [];
        foreach ($this->games->findLinkedToTournamentMatches($matchIds) as $game) {
            if (!$this->authorization->isGranted(GameVoter::VIEW, $game)) {
                continue;
            }
            $matchId = $game->getTournamentMatch()?->getId();
            if ($matchId === null) {
                continue;
            }
            $visible[(int) $matchId] = $game;
        }
        if ($visible === []) {
            return [];
        }

        $notes = $this->balls->aggregateShotNotesByPlayerPerGame(
            $playerId,
            array_map(static fn (Game $game): int => (int) $game->getId(), array_values($visible)),
        );

        $stats = [];
        foreach ($visible as $matchId => $game) {
            $gameNotes = $notes[(int) $game->getId()] ?? [];
            $stats[$matchId] = [
                'gameId' => (int) $game->getId(),
                'shootingRate' => $this->rate($gameNotes['tir'] ?? null),
                'pointingRate' => $this->rate($gameNotes['point'] ?? null),
            ];
        }

        return $stats;
    }

    /**
     * @param array{p2: int, p1: int, p0: int, m1: int, m2: int}|null $notes
     */
    private function rate(?array $notes): ?float
    {
        if ($notes === null) {
            return null;
        }

        return $this->successRate->fromNoteCounts($notes['p2'], $notes['p1'], $notes['p0'], $notes['m1'], $notes['m2']);
    }
}
