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
        /** Set only when the viewer may open the linked tracked match. */
        public ?int $statsGameId = null,
        public ?float $shootingRate = null,
        public ?float $pointingRate = null,
        public bool $bye = false,
        public ?string $tournamentName = null,
        public ?string $opponentName = null,
    ) {
    }
}
