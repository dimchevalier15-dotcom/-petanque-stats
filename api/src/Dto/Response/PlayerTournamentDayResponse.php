<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class PlayerTournamentDayResponse
{
    /**
     * @param list<string> $partners
     * @param list<string> $opponents
     * @param list<PlayerTournamentMatchResponse> $matches
     * @param list<PlayerTournamentDayScoutResponse> $scout
     */
    public function __construct(
        public int $tournamentId,
        public string $name,
        public string $status,
        public string $state,
        public ?int $dayNumber,
        public ?string $phase,
        public ?string $playoffRound,
        public ?int $laneNumber,
        public array $partners,
        public array $opponents,
        public ?int $scoreFor,
        public ?int $scoreAgainst,
        public ?PlayerTournamentDayStandingResponse $standing,
        public ?PlayerTournamentDayHeadToHeadResponse $headToHead,
        public array $matches = [],
        public array $scout = [],
    ) {
    }
}
