<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class TournamentRankingGroupResponse
{
    /**
     * @param list<TournamentStandingResponse> $rows
     */
    public function __construct(
        public int $number,
        public array $rows,
        public bool $tieUnresolved,
    ) {
    }
}
