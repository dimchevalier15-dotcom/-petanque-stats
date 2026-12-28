<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class TournamentDetailResponse
{
    /**
     * @param list<int> $excludedLaneNumbers
     * @param list<TournamentTeamResponse> $teams
     * @param list<TournamentMemberResponse>|null $members
     * @param list<TournamentDayResponse> $days
     * @param list<TournamentTeamPlayerResponse> $meleePlayers
     * @param list<TournamentStageResponse> $stages
     */
    public function __construct(
        public int $id,
        public string $publicUuid,
        public string $name,
        public ?string $description,
        public string $status,
        public string $format,
        public ?string $startsAt,
        public ?string $endsAt,
        public int $minPlayersPerTeam,
        public int $maxPlayersPerTeam,
        public int $pointsForWin,
        public int $pointsForDraw,
        public bool $drawsAllowed,
        public int $numberOfLanes,
        public array $excludedLaneNumbers,
        public ?string $rules,
        public bool $viewerIsAdmin,
        public ?int $viewerTeamId,
        public bool $canFinish,
        public array $teams,
        public ?array $members,
        public array $days,
        public TournamentRankingResponse $ranking,
        public array $stages,
        public bool $seedingLocked = false,
        public array $meleePlayers = [],
        public string $registration = 'unofficial',
        /** Whether the viewer counts this tournament in their record; null when they do not play it. */
        public ?bool $viewerParticipationCounted = null,
        public ?CountryItem $country = null,
        public string $createdAt = '',
    ) {
    }
}
