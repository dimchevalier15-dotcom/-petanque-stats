<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Entity\Tournament;
use App\Repository\TournamentMeleeAssignmentRepository;
use App\Repository\TournamentMeleeEntryRepository;

final class SuperMeleeStandings
{
    public function __construct(
        private TournamentMeleeEntryRepository $entries,
        private TournamentMeleeAssignmentRepository $assignments,
        private SuperMeleeRanking $ranking,
        private SuperMeleePlayerLabel $labels,
    ) {
    }

    /**
     * @return list<TournamentStanding>
     */
    public function rank(Tournament $tournament): array
    {
        $players = [];
        foreach ($this->entries->findForTournament($tournament) as $entry) {
            $player = $entry->getPlayer();
            $players[] = [
                'id' => (int) $player->getId(),
                'name' => $this->labels->of($player),
            ];
        }

        return $this->ranking->rank($players, $this->scoredMatches($tournament));
    }

    /**
     * @return list<array{home: list<int>, away: list<int>, score1: int, score2: int}>
     */
    private function scoredMatches(Tournament $tournament): array
    {
        /** @var array<int, array{home: list<int>, away: list<int>, score1: ?int, score2: ?int}> $grouped */
        $grouped = [];
        foreach ($this->assignments->findForTournament($tournament) as $assignment) {
            $match = $assignment->getMatch();
            if (!$match->isFinished()) {
                continue;
            }
            $matchId = (int) $match->getId();
            if (!isset($grouped[$matchId])) {
                $grouped[$matchId] = [
                    'home' => [],
                    'away' => [],
                    'score1' => $match->getScore1(),
                    'score2' => $match->getScore2(),
                ];
            }
            $side = $assignment->getSide() === 1 ? 'home' : 'away';
            $grouped[$matchId][$side][] = (int) $assignment->getPlayer()->getId();
        }
        $matches = [];
        foreach ($grouped as $match) {
            if ($match['score1'] === null || $match['score2'] === null || $match['score1'] === $match['score2']) {
                continue;
            }
            $matches[] = [
                'home' => $match['home'],
                'away' => $match['away'],
                'score1' => $match['score1'],
                'score2' => $match['score2'],
            ];
        }

        return $matches;
    }
}
