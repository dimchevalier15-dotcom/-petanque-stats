<?php

declare(strict_types=1);

namespace App\Service\Tournament\Record;

use App\Enum\TournamentRegistration;

final readonly class PlayerTournamentInteractionsFilter
{
    /**
     * @param list<TournamentRegistration> $registrations
     */
    public function __construct(
        public ?int $season,
        public ?int $teamSize,
        public array $registrations,
        public bool $showRefused,
    ) {
    }
}
