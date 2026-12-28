<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

final class UpdateTournamentParticipationRequest
{
    #[Assert\NotNull]
    public ?bool $counted = null;
}
