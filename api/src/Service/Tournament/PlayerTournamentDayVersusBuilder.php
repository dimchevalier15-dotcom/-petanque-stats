<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Dto\Response\TournamentDetailResponse;
use App\Dto\Response\TournamentTeamResponse;

/** Stage-seeded teams so Jour J can reuse the tournament match card. */
final class PlayerTournamentDayVersusBuilder
{
    /**
     * @return list<TournamentTeamResponse>
     */
    public function teams(TournamentDetailResponse $detail, ?int $stageId): array
    {
        $stage = null;
        foreach ($detail->stages as $candidate) {
            if ($candidate->id === $stageId) {
                $stage = $candidate;
                break;
            }
        }
        if ($stage === null || $stage->position <= 1) {
            return $detail->teams;
        }
        $seeds = [];
        foreach ($stage->seeds as $entry) {
            $seeds[$entry['teamId']] = $entry['seed'];
        }
        $teams = [];
        foreach ($detail->teams as $team) {
            $teams[] = new TournamentTeamResponse(
                $team->id,
                $team->name,
                $team->players,
                $team->customName,
                $seeds[$team->id] ?? null,
            );
        }

        return $teams;
    }
}