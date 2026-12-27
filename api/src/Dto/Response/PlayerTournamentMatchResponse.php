<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class PlayerTournamentMatchResponse
{
    /**
     * @param list<TournamentTeamPlayerResponse> $partners
     * @param list<TournamentTeamPlayerResponse> $opponents
     */
    public function __construct(
        public int $id,
        public string $system,
        public int $round,
        public ?string $playoffRound,
        public int $scoreFor,
        public int $scoreAgainst,
        public array $partners,
        public array $opponents,
    ) {
    }
}
