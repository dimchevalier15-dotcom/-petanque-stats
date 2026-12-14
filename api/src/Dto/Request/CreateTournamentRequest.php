<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Enum\SlovakDistribution;
use App\Enum\TournamentFormat;
use Symfony\Component\Validator\Constraints as Assert;

final class CreateTournamentRequest
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    public string $name = '';

    #[Assert\Length(max: 2000)]
    public ?string $description = null;

    /**
     * @var list<int>
     */
    #[Assert\Count(min: 1)]
    #[Assert\All([new Assert\Positive()])]
    public array $administratorUserIds = [];

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 10)]
    public int $minPlayersPerTeam = 1;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 10)]
    public int $maxPlayersPerTeam = 1;

    #[Assert\NotNull]
    #[Assert\Range(min: 0, max: 20)]
    public int $pointsForWin = 1;

    #[Assert\NotNull]
    #[Assert\Range(min: 0, max: 20)]
    public int $pointsForDraw = 0;

    #[Assert\NotNull]
    public bool $drawsAllowed = false;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 40)]
    public int $numberOfLanes = 1;

    /**
     * @var list<int>
     */
    #[Assert\All([new Assert\Positive()])]
    public array $excludedLaneNumbers = [];

    #[Assert\Date]
    public ?string $startsAt = null;

    #[Assert\Date]
    public ?string $endsAt = null;

    #[Assert\NotBlank]
    #[Assert\Choice(callback: [TournamentFormat::class, 'values'])]
    public string $format = 'championship_single_playoffs_8';

    public ?int $swissRounds = null;

    public ?int $playoffQualifiers = null;

    #[Assert\Length(max: 8000)]
    public ?string $rules = null;

    #[Assert\Range(min: 1, max: 16)]
    public ?int $slovakGroupCount = null;

    #[Assert\Range(min: 2, max: 16)]
    public ?int $slovakTeamsPerGroup = null;

    #[Assert\Range(min: 1, max: 15)]
    public ?int $slovakQualifiersPerGroup = null;

    #[Assert\Choice(callback: [SlovakDistribution::class, 'values'])]
    public ?string $slovakDistribution = null;

    public ?int $meleeRounds = null;
}
