<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Dto\Response\TournamentRankingResponse;
use App\Entity\TournamentStage;
use App\Entity\TournamentTeam;
use App\Entity\TournamentTeamPlayer;
use App\Enum\TournamentSystem;
use App\Repository\TournamentMeleeEntryRepository;
use App\Repository\TournamentTeamRepository;
use App\Service\Tournament\SuperMeleePlayerLabel;
use App\Service\Tournament\SuperMeleeTable;
use App\Service\Tournament\TournamentFormatPolicy;
use App\Service\Tournament\TournamentRuleException;
use Doctrine\ORM\EntityManagerInterface;

final class MeleeStageEngine implements StageEngine
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private StageRoster $roster,
        private StageRankingFactory $rankingFactory,
        private TournamentMeleeEntryRepository $entries,
        private TournamentTeamRepository $teams,
        private SuperMeleePlayerLabel $labels,
        private TournamentFormatPolicy $formats,
        private SuperMeleeTable $tables,
    ) {
    }

    public function supports(TournamentSystem $system): bool
    {
        return $system === TournamentSystem::MELEE;
    }

    public function start(TournamentStage $stage): void
    {
        if ($this->teams->findForTournament($stage->getTournament()) !== []) {
            $this->roster->seed($stage, $this->roster->openingField($stage));

            return;
        }
        $teamSize = $stage->intSetting('teamSize', 2);
        $players = [];
        foreach ($this->entries->findActiveForTournament($stage->getTournament()) as $entry) {
            $players[] = $entry->getPlayer();
        }
        $missing = $this->formats->missingPlayers(count($players), $teamSize);
        if ($missing > 0) {
            throw new TournamentRuleException(
                'melee_incomplete',
                sprintf('%d players are missing to form a match.', $missing),
                422,
                $missing,
            );
        }
        $sizes = $this->tables->teams(count($players), $teamSize);
        if (count($sizes) < 2) {
            throw new TournamentRuleException('not_enough_teams', 'Mêlée needs enough players for at least two teams.', 422);
        }
        shuffle($players);
        $tournament = $stage->getTournament();
        $offset = 0;
        foreach ($sizes as $size) {
            $group = array_slice($players, $offset, $size);
            $offset += $size;
            $names = [];
            foreach ($group as $player) {
                $names[] = $this->labels->of($player);
            }
            $team = new TournamentTeam($tournament, implode(' / ', $names));
            $this->entityManager->persist($team);
            foreach ($group as $player) {
                $this->entityManager->persist(new TournamentTeamPlayer($team, $player));
            }
        }
        $this->entityManager->flush();
        $this->roster->seed($stage, $this->roster->openingField($stage));
    }

    public function generateNext(TournamentStage $stage): void
    {
        if ($this->isComplete($stage)) {
            throw new TournamentRuleException('tournament_complete', 'The mêlée teams are already drawn.', 422);
        }
        $this->start($stage);
    }

    public function isComplete(TournamentStage $stage): bool
    {
        return count($this->roster->entries($stage)) >= 2;
    }

    public function ranking(TournamentStage $stage): TournamentRankingResponse
    {
        $rows = [];
        foreach ($this->roster->seededIds($stage) as $teamId) {
            $rows[] = ['teamId' => $teamId, 'qualified' => true];
        }

        return $this->rankingFactory->build($stage, $rows);
    }

    public function qualified(TournamentStage $stage): array
    {
        $qualified = [];
        foreach ($this->roster->seededIds($stage) as $index => $teamId) {
            $qualified[] = ['teamId' => $teamId, 'seedRank' => $index + 1, 'groupNumber' => 1];
        }

        return $qualified;
    }
}
