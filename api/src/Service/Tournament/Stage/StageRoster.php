<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Entity\TournamentStage;
use App\Entity\TournamentStageEntry;
use App\Entity\TournamentTeam;
use App\Enum\StageDistribution;
use App\Enum\TournamentSystem;
use App\Repository\TournamentStageEntryRepository;
use App\Repository\TournamentTeamRepository;
use App\Service\Tournament\CrossGroupSeeding;
use App\Service\Tournament\SlovakMastersDistribution;
use App\Service\Tournament\TournamentRuleException;
use Doctrine\ORM\EntityManagerInterface;

final class StageRoster
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TournamentTeamRepository $teams,
        private TournamentStageEntryRepository $entries,
        private SlovakMastersDistribution $distribution,
        private CrossGroupSeeding $crossGroups,
    ) {
    }

    /**
     * @param list<array{teamId: int, seedRank: int, groupNumber: int}> $qualified
     */
    public function seed(TournamentStage $stage, array $qualified): void
    {
        if ($this->entries->findForStage($stage) !== []) {
            return;
        }
        $teams = [];
        foreach ($this->teams->findForTournament($stage->getTournament()) as $team) {
            $teams[(int) $team->getId()] = $team;
        }
        $groupCount = $this->groupCount($stage, count($qualified));
        $ordered = $qualified;
        usort($ordered, static fn (array $left, array $right): int => $left['seedRank'] <=> $right['seedRank']);
        $ids = [];
        foreach ($ordered as $row) {
            $ids[] = $row['teamId'];
        }
        $groups = $this->groupsFor($stage, $ids, $groupCount);
        $tieBreak = $this->distribution->shuffled($ids);
        $tieRank = [];
        foreach ($tieBreak as $index => $teamId) {
            $tieRank[$teamId] = $index + 1;
        }
        $seedRank = [];
        foreach ($ids as $index => $teamId) {
            $seedRank[$teamId] = $index + 1;
        }
        foreach ($groups as $groupNumber => $teamIds) {
            foreach ($teamIds as $teamId) {
                if (!isset($teams[$teamId])) {
                    throw new TournamentRuleException('unknown_team', 'A qualified team is missing.', 422);
                }
                $this->entityManager->persist(new TournamentStageEntry(
                    $stage,
                    $teams[$teamId],
                    $seedRank[$teamId],
                    $groupNumber,
                    $tieRank[$teamId],
                ));
            }
        }
    }

    /**
     * @return list<TournamentStageEntry>
     */
    public function entries(TournamentStage $stage): array
    {
        return $this->entries->findForStage($stage);
    }

    /**
     * @return list<int>
     */
    public function seededIds(TournamentStage $stage): array
    {
        $entries = $this->entries($stage);
        usort($entries, static fn (TournamentStageEntry $left, TournamentStageEntry $right): int => $left->getSeedRank() <=> $right->getSeedRank());
        $ids = [];
        foreach ($entries as $entry) {
            $ids[] = (int) $entry->getTeam()->getId();
        }

        return $ids;
    }

    /**
     * Bracket order for the opening knockout round.
     * Two qualifiers from the same group are kept in opposite halves.
     *
     * @return list<int>
     */
    public function bracketIds(TournamentStage $stage): array
    {
        $entries = $this->entries($stage);
        usort($entries, static fn (TournamentStageEntry $left, TournamentStageEntry $right): int => $left->getSeedRank() <=> $right->getSeedRank());
        $groups = [];
        foreach ($entries as $entry) {
            $groups[$entry->getGroupNumber()][] = (int) $entry->getTeam()->getId();
        }
        ksort($groups);
        if (count($groups) < 2) {
            return $this->seededIds($stage);
        }
        foreach ($groups as $teamIds) {
            if (count($teamIds) !== 2) {
                return $this->seededIds($stage);
            }
        }

        return $this->crossGroups->order(array_values($groups));
    }

    /**
     * @return array<int, list<int>>
     */
    public function idsByGroup(TournamentStage $stage): array
    {
        $groups = [];
        foreach ($this->entries($stage) as $entry) {
            $groups[$entry->getGroupNumber()][] = (int) $entry->getTeam()->getId();
        }
        ksort($groups);

        return $groups;
    }

    /**
     * @return array<int, int>
     */
    public function tieBreak(TournamentStage $stage): array
    {
        $order = [];
        foreach ($this->entries($stage) as $entry) {
            $order[(int) $entry->getTeam()->getId()] = $entry->getTieBreakOrder();
        }

        return $order;
    }

    /**
     * @return array<int, TournamentTeam>
     */
    public function teams(TournamentStage $stage): array
    {
        $teams = [];
        foreach ($this->entries($stage) as $entry) {
            $teams[(int) $entry->getTeam()->getId()] = $entry->getTeam();
        }

        return $teams;
    }

    /**
     * @return list<array{teamId: int, seedRank: int, groupNumber: int}>
     */
    public function openingField(TournamentStage $stage): array
    {
        $rows = [];
        foreach ($this->teams->findForTournament($stage->getTournament()) as $team) {
            $rows[] = [
                'id' => (int) $team->getId(),
                'seeding' => $team->getSeedingWeight() ?? 0,
                'registeredAt' => $team->getCreatedAt()->getTimestamp(),
            ];
        }
        $ranked = $this->distribution->rankIds($rows);
        $qualified = [];
        foreach ($ranked as $index => $teamId) {
            $qualified[] = ['teamId' => $teamId, 'seedRank' => $index + 1, 'groupNumber' => 1];
        }

        return $qualified;
    }

    private function groupCount(TournamentStage $stage, int $teamCount): int
    {
        if ($stage->getSystem() === TournamentSystem::DOUBLE_ELIM_POOLS) {
            if ($teamCount < 4 || $teamCount % 4 !== 0) {
                throw new TournamentRuleException('masters_team_count', 'Double-Elimination Pools need a multiple of 4 teams.', 422);
            }

            return intdiv($teamCount, 4);
        }
        if ($stage->getSystem() === TournamentSystem::ROUND_ROBIN) {
            $groupCount = max(1, $stage->intSetting('groupCount', 1));
            if ($groupCount > $teamCount) {
                throw new TournamentRuleException('invalid_groups', 'There are fewer teams than groups.', 422);
            }
            if (intdiv($teamCount, $groupCount) < 2) {
                throw new TournamentRuleException('invalid_groups', 'Each Round Robin group needs at least two teams.', 422);
            }

            return $groupCount;
        }

        return 1;
    }

    /**
     * @param list<int> $seededIds
     * @return array<int, list<int>>
     */
    private function groupsFor(TournamentStage $stage, array $seededIds, int $groupCount): array
    {
        if ($groupCount === 1) {
            return [1 => $seededIds];
        }
        $distribution = StageDistribution::tryFrom($stage->stringSetting('distribution', StageDistribution::FIXED_SEEDING->value));
        if ($distribution === StageDistribution::RANDOM) {
            return $this->distribution->deal($this->distribution->shuffled($seededIds), $groupCount);
        }

        return $this->distribution->snake($seededIds, $groupCount);
    }
}
