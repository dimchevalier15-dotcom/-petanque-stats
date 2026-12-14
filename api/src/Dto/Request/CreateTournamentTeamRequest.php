<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

final class CreateTournamentTeamRequest
{
    #[Assert\Length(max: 120)]
    public string $name = '';

    /**
     * @var list<int>
     */
    #[Assert\All([new Assert\Positive()])]
    public array $playerIds = [];

    #[Assert\Range(min: 0, max: 1000000)]
    public ?int $seeding = null;
}
