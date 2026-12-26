<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Dto\Response\TournamentRankingResponse;
use App\Entity\TournamentDay;
use App\Entity\TournamentStage;
use App\Enum\TournamentSystem;
use App\Repository\TournamentMatchRepository;
use App\Service\Tournament\SwissPairing;
use App\Service\Tournament\SwissStanding;
use App\Service\Tournament\TournamentPairKey;
use App\Service\Tournament\TournamentRuleException;

final class SwissStageEngine implements StageEngine
{
    public function __construct(
        private StageRoster $roster,
        private StageRoundWriter $writer,
        private StageRankingFactory $rankingFactory,
        private SwissPairing $pairing,
        private SwissStanding $standing,
        private TournamentMatchRepository $matches,
    ) {
    }

    public function supports(TournamentSystem $system): bool
    {
        return $system === TournamentSystem::SWISS;
    }

    public function start(TournamentStage $stage): void
    {
        $this->generateNext($stage);
    }

    public function generateNext(TournamentStage $stage): void
    {
        $days = $this->writer->days($stage);
        $this->writer->assertCurrentRoundScored($stage);
        $rounds = $stage->intSetting('rounds');
        if (count($days) >= $rounds) {
            throw new TournamentRuleException('tournament_complete', 'Every Swiss round is already generated.', 422);
        }
        $teamIds = $this->roster->seededIds($stage);
        [$wins, $byeCounts, $blocked] = $this->state($days);
        $plan = $this->pairing->plan($teamIds, $wins, $byeCounts, $blocked, $teamIds);
        $this->writer->persist(
            $stage,
            $this->roster->teams($stage),
            count($days) + 1,
            $plan->pairs,
            $plan->byeTeamId === null ? [] : [$plan->byeTeamId],
            [],
            $teamIds,
        );
    }

    public function isComplete(TournamentStage $stage): bool
    {
        $days = $this->writer->days($stage);
        if (count($days) < $stage->intSetting('rounds')) {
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
        $rows = $this->rows($stage);
        $qualifiers = $stage->intSetting('qualifiers');
        $mapped = [];
        foreach ($rows as $index => $row) {
            $mapped[] = [
                'teamId' => $row['teamId'],
                'wins' => $row['wins'],
                'losses' => $row['losses'],
                'played' => $row['played'],
                'qualified' => $qualifiers > 0 && $index < $qualifiers,
            ];
        }
        $tied = $qualifiers > 0 && $this->standing->cutoffTied($rows, $qualifiers);

        return $this->rankingFactory->build($stage, $mapped, $tied);
    }

    public function qualified(TournamentStage $stage): array
    {
        $rows = $this->rows($stage);
        $qualifiers = $stage->intSetting('qualifiers');
        if ($qualifiers < 1) {
            $qualifiers = count($rows);
        }
        if ($this->standing->cutoffTied($rows, $qualifiers)) {
            throw new TournamentRuleException('tie_unresolved', 'The last qualifying place is tied. Nothing was generated.', 422);
        }
        $qualified = [];
        foreach (array_slice($rows, 0, $qualifiers) as $index => $row) {
            $qualified[] = ['teamId' => $row['teamId'], 'seedRank' => $index + 1, 'groupNumber' => 1];
        }

        return $qualified;
    }

    /**
     * @return list<array{teamId: int, wins: int, played: int, losses: int}>
     */
    private function rows(TournamentStage $stage): array
    {
        $matches = [];
        $byes = [];
        foreach ($this->writer->days($stage) as $day) {
            foreach ($day->getByeTeamIds() as $teamId) {
                $byes[] = $teamId;
            }
            foreach ($this->matches->findForDay($day) as $match) {
                if (!$match->isFinished() || $match->getTeam1() === null || $match->getTeam2() === null) {
                    continue;
                }
                $matches[] = [
                    (int) $match->getTeam1()->getId(),
                    (int) $match->getTeam2()->getId(),
                    (int) $match->getScore1(),
                    (int) $match->getScore2(),
                ];
            }
        }

        return $this->standing->rank($this->roster->seededIds($stage), $matches, $byes);
    }

    /**
     * @param list<TournamentDay> $days
     * @return array{0: array<int, int>, 1: array<int, int>, 2: array<string, true>}
     */
    private function state(array $days): array
    {
        $wins = [];
        $byeCounts = [];
        $blocked = [];
        foreach ($days as $day) {
            foreach ($day->getByeTeamIds() as $teamId) {
                $wins[$teamId] = ($wins[$teamId] ?? 0) + 1;
                $byeCounts[$teamId] = ($byeCounts[$teamId] ?? 0) + 1;
            }
            foreach ($this->matches->findForDay($day) as $match) {
                $team1 = $match->getTeam1();
                $team2 = $match->getTeam2();
                if ($team1 === null || $team2 === null) {
                    continue;
                }
                $blocked[TournamentPairKey::of((int) $team1->getId(), (int) $team2->getId())] = true;
                $winner = $match->winnerTeam();
                if ($winner !== null) {
                    $winnerId = (int) $winner->getId();
                    $wins[$winnerId] = ($wins[$winnerId] ?? 0) + 1;
                }
            }
        }

        return [$wins, $byeCounts, $blocked];
    }
}
