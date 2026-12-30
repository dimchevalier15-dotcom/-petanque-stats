<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Dto\Response\PlayerTournamentMatchResponse;
use App\Entity\Player;
use App\Entity\User;
use App\Service\Tournament\Record\PlayerTournamentRecordService;

/** Matches the player has already played against the upcoming opponents, across tournaments. */
final class PlayerTournamentDayCareerDuels
{
    public function __construct(
        private PlayerTournamentRecordService $records,
    ) {
    }

    /**
     * @param list<int> $opponentIds
     * @return list<PlayerTournamentMatchResponse>
     */
    public function against(User $viewer, Player $player, array $opponentIds): array
    {
        if ($opponentIds === []) {
            return [];
        }
        $record = $this->records->recordFor((int) $player->getId(), $viewer);
        if ($record === null) {
            return [];
        }
        $wanted = array_fill_keys($opponentIds, true);
        $matches = [];
        foreach ($record->tournaments as $entry) {
            if (!$entry->participationCounted) {
                continue;
            }
            foreach ($entry->matches as $match) {
                if (!$this->faced($match, $wanted)) {
                    continue;
                }
                $matches[] = $this->named($match, $entry->name);
            }
        }

        return $matches;
    }

    /**
     * @param array<int, true> $wanted
     */
    private function faced(PlayerTournamentMatchResponse $match, array $wanted): bool
    {
        foreach ($match->opponents as $opponent) {
            if (isset($wanted[$opponent->id])) {
                return true;
            }
        }

        return false;
    }

    private function named(PlayerTournamentMatchResponse $match, string $tournamentName): PlayerTournamentMatchResponse
    {
        return new PlayerTournamentMatchResponse(
            $match->id,
            $match->system,
            $match->round,
            $match->playoffRound,
            $match->scoreFor,
            $match->scoreAgainst,
            $match->partners,
            $match->opponents,
            $match->statsGameId,
            $match->shootingRate,
            $match->pointingRate,
            $match->bye,
            $tournamentName,
        );
    }
}
