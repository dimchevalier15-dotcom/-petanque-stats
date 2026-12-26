<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class TournamentDayResponse
{
    /**
     * @param list<int> $excludedLaneNumbers
     * @param list<int> $usableLaneNumbers
     * @param list<TournamentMatchResponse> $matches
     * @param list<int> $byeTeamIds
     * @param list<int> $exemptTeamIds
     * @param list<int> $drawOrder
     */
    public function __construct(
        public int $id,
        public int $number,
        public string $phase,
        public string $status,
        public ?string $playoffRound,
        public ?string $closedAt,
        public array $excludedLaneNumbers,
        public array $usableLaneNumbers,
        public bool $readyToClose,
        public bool $deletable,
        public array $matches,
        public array $byeTeamIds = [],
        public array $exemptTeamIds = [],
        public ?string $bracketKey = null,
        public ?int $stageId = null,
        public array $drawOrder = [],
    ) {
    }
}
