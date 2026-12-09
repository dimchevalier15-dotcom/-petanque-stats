<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

final class UpdateTournamentDayMatchesRequest
{
    /**
     * Each entry changes one match of the day: its two teams (both or none) and/or its lane.
     *
     * @var list<array{matchId: int, team1Id?: int, team2Id?: int, laneNumber?: int}>
     */
    #[Assert\Count(min: 1, max: 200)]
    #[Assert\All([
        new Assert\Collection(
            fields: [
                'matchId' => new Assert\Required([new Assert\Type('int'), new Assert\Positive()]),
                'team1Id' => new Assert\Optional([new Assert\Type('int'), new Assert\Positive()]),
                'team2Id' => new Assert\Optional([new Assert\Type('int'), new Assert\Positive()]),
                'laneNumber' => new Assert\Optional([new Assert\Type('int'), new Assert\Positive()]),
            ],
            allowExtraFields: false,
        ),
    ])]
    public array $matches = [];
}
