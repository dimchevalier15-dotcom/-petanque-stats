<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class PlayerTournamentEntryResponse
{
    /**
     * @param list<TournamentTeamPlayerResponse> $teammates
     * @param list<PlayerTournamentMatchResponse> $matches
     */
    public function __construct(
        public int $tournamentId,
        public string $name,
        public string $date,
        public string $status,
        public bool $countsInStats,
        public bool $randomTeams,
        public ?int $teamSize,
        public ?int $teamCount,
        public array $teammates,
        public ?TournamentResultResponse $result,
        public array $matches,
        public string $registration,
        /** False when the player said they did not play this tournament. */
        public bool $participationCounted,
        /** True when the signed-in user may open the tournament page. */
        public bool $viewerCanOpen = false,
    ) {
    }
}
