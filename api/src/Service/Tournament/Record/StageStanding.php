<?php

declare(strict_types=1);

namespace App\Service\Tournament\Record;

final class StageStanding
{
    /**
     * @param list<int> $teamIds every team that entered the stage
     * @param array<int, int> $ranks team id to rank; inside its own pool when the stage has several
     */
    public function __construct(
        public array $teamIds,
        public array $ranks,
        public bool $elimination,
        public bool $severalPools = false,
    ) {
    }
}
