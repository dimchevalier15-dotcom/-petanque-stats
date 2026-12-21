<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Dto\Response\TournamentRankingResponse;
use App\Entity\TournamentStage;
use App\Enum\TournamentSystem;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.tournament.stage_engine')]
interface StageEngine
{
    public function supports(TournamentSystem $system): bool;

    public function start(TournamentStage $stage): void;

    public function generateNext(TournamentStage $stage): void;

    public function isComplete(TournamentStage $stage): bool;

    public function ranking(TournamentStage $stage): TournamentRankingResponse;

    /**
     * @return list<array{teamId: int, seedRank: int, groupNumber: int}>
     */
    public function qualified(TournamentStage $stage): array;
}
