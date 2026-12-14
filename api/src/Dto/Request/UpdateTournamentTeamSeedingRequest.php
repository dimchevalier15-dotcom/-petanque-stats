<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

final class UpdateTournamentTeamSeedingRequest
{
    #[Assert\NotNull]
    #[Assert\Range(min: 0, max: 1000000)]
    public int $seeding = 0;
}
