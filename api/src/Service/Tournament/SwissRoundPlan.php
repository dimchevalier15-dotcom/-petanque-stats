<?php

declare(strict_types=1);

namespace App\Service\Tournament;

final class SwissRoundPlan
{
    /**
     * @param list<array{0: int, 1: int}> $pairs
     */
    public function __construct(
        public array $pairs,
        public ?int $byeTeamId,
    ) {
    }
}
