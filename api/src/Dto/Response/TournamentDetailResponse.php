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
        public ?int $swissRounds,
        public ?int $playoffQualifiers,
        public ?string $rules,
        public bool $viewerIsAdmin,
        public ?int $viewerTeamId,
        public bool $playoffsGenerated,
        public bool $canFinish,
        public array $teams,
        public ?array $members,
        public array $days,
        public TournamentRankingResponse $ranking,
        public ?int $slovakGroupCount = null,
        public ?int $slovakTeamsPerGroup = null,
        public ?int $slovakQualifiersPerGroup = null,
        public ?string $slovakDistribution = null,
        public bool $seedingLocked = false,
        public ?int $meleeRounds = null,
        public array $meleePlayers = [],
    ) {
    }
}
