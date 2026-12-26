<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Dto\Response\TournamentRankingResponse;
use App\Entity\TournamentStage;
use App\Enum\TournamentSystem;
use App\Repository\TournamentMatchRepository;
use App\Service\Tournament\SlovakMastersRanking;
use App\Service\Tournament\SlovakMastersRoundRobin;
use App\Service\Tournament\TournamentRuleException;

final class RoundRobinStageEngine implements StageEngine
{
    public function __construct(
        private StageRoster $roster,
        private StageRoundWriter $writer,
        private StageRankingFactory $rankingFactory,
        private SlovakMastersRoundRobin $roundRobin,
        private SlovakMastersRanking $ranking,
        private TournamentMatchRepository $matches,
    ) {
    }

    public function supports(TournamentSystem $system): bool
    {
        return $system === TournamentSystem::ROUND_ROBIN;
    }

    public function start(TournamentStage $stage): void
    {
        if ($this->writer->days($stage) !== []) {
            throw new TournamentRuleException('conflict', 'The Round Robin schedule is already generated.', 409);
        }
        $groups = $this->roster->idsByGroup($stage);
        $rounds = [];
        foreach ($groups as $teamIds) {
            foreach ($this->roundRobin->rounds($teamIds) as $index => $round) {
                $rounds[$index]['pairs'] = [...($rounds[$index]['pairs'] ?? []), ...$round['pairs']];
                $rounds[$index]['byes'] = [...($rounds[$index]['byes'] ?? []), ...$round['byes']];
            }
        }
        $teams = $this->roster->teams($stage);
        foreach ($rounds as $index => $round) {
            if ($round['pairs'] === []) {
                throw new TournamentRuleException('not_enough_teams', 'Each Round Robin group needs at least two teams.', 422);
            }
            $this->writer->persist(
                $stage,
                $teams,
                $index + 1,
                $round['pairs'],
                $round['byes'],
            );
        }
    }

    public function generateNext(TournamentStage $stage): void
    {
        if ($this->isComplete($stage)) {
            throw new TournamentRuleException('tournament_complete', 'Every Round Robin match is already generated.', 422);
        }
        throw new TournamentRuleException('round_not_ready', 'Score every Round Robin match before moving on.', 422);
    }

    public function isComplete(TournamentStage $stage): bool
    {
        $days = $this->writer->days($stage);
        if ($days === []) {
            return false;
        }
        foreach ($days as $day) {
            if (!$this->writer->dayIsScored($day)) {
                return false;
            }
        }

        return true;
    }

    public function ranking(TournamentStage $stage): TournamentRankingResponse
    {
        $groups = [];
        $flat = [];
        $qualifiers = $stage->intSetting('qualifiersPerGroup');
        foreach ($this->groupRows($stage) as $groupNumber => $rows) {
            $mapped = [];
            foreach ($rows as $index => $row) {
                $item = [
                    'teamId' => $row['teamId'],
                    'wins' => $row['wins'],
                    'losses' => $row['losses'],
                    'played' => $row['played'],
                    'pointsFor' => $row['pointsFor'],
                    'pointsAgainst' => $row['pointsAgainst'],
                    'qualified' => $qualifiers > 0 && $index < $qualifiers,
                ];
                $mapped[] = $item;
                $flat[] = $item;
            }
            $groups[] = ['number' => $groupNumber, 'rows' => $mapped];
        }

        return $this->rankingFactory->build($stage, $flat, false, $groups);
    }

    public function qualified(TournamentStage $stage): array
    {
        $qualifiers = $stage->intSetting('qualifiersPerGroup');
        $qualified = [];
        $seed = 1;
        $byPlace = [];
        foreach ($this->groupRows($stage) as $groupNumber => $rows) {
            $take = $qualifiers > 0 ? min($qualifiers, count($rows)) : count($rows);
            foreach (array_slice($rows, 0, $take) as $place => $row) {
                $byPlace[$place][] = ['teamId' => $row['teamId'], 'groupNumber' => $groupNumber];
            }
        }
        ksort($byPlace);
        foreach ($byPlace as $placeRows) {
            foreach ($placeRows as $row) {
                $qualified[] = ['teamId' => $row['teamId'], 'seedRank' => $seed, 'groupNumber' => $row['groupNumber']];
                ++$seed;
            }
        }

        return $qualified;
    }

    /**
     * @return array<int, list<array{teamId: int, position: int, played: int, wins: int, losses: int, pointsFor: int, pointsAgainst: int, pointsDifference: int}>>
     */
    private function groupRows(TournamentStage $stage): array
    {
        $tieBreak = $this->roster->tieBreak($stage);
        $matchesByGroup = [];
        foreach ($this->writer->days($stage) as $day) {
            foreach ($this->matches->findForDay($day) as $match) {
                $home = $match->getTeam1();
                $away = $match->getTeam2();
                if ($home === null || $away === null || !$match->isFinished()) {
                    continue;
                }
                $groupNumber = $this->groupOf($stage, (int) $home->getId());
                $matchesByGroup[$groupNumber][] = [
                    (int) $home->getId(),
                    (int) $away->getId(),
                    (int) $match->getScore1(),
                    (int) $match->getScore2(),
                ];
            }
        }
        $ranked = [];
        foreach ($this->roster->idsByGroup($stage) as $groupNumber => $teamIds) {
            $ranked[$groupNumber] = $this->ranking->rank($teamIds, $matchesByGroup[$groupNumber] ?? [], $tieBreak);
        }

        return $ranked;
    }

    private function groupOf(TournamentStage $stage, int $teamId): int
    {
        foreach ($this->roster->idsByGroup($stage) as $groupNumber => $teamIds) {
            if (in_array($teamId, $teamIds, true)) {
                return $groupNumber;
            }
        }

        return 1;
    }
}
