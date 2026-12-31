<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\Response\TournamentSearchResponse;
use App\Repository\TournamentRepository;

final class AdminTournamentService
{
    public function __construct(
        private TournamentRepository $tournaments,
    ) {
    }

    /**
     * @return list<TournamentSearchResponse>
     */
    public function searchByName(string $query): array
    {
        $prefix = trim($query);
        if (mb_strlen($prefix) < 2) {
            return [];
        }
        $results = [];
        foreach ($this->tournaments->searchByNamePrefix($prefix) as $tournament) {
            $results[] = new TournamentSearchResponse((int) $tournament->getId(), $tournament->getName());
        }

        return $results;
    }
}