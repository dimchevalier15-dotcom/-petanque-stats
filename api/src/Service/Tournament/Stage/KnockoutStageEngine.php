<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Dto\Response\TournamentRankingResponse;
use App\Entity\TournamentDay;
use App\Entity\TournamentStage;
use App\Entity\TournamentTeam;
use App\Enum\TournamentPlayoffRound;
use App\Enum\TournamentSystem;
use App\Service\Tournament\KnockoutDraw;
use App\Service\Tournament\KnockoutPlaces;
use App\Service\Tournament\PlayoffSeeding;
use App\Service\Tournament\TournamentRuleException;

final class KnockoutStageEngine implements PlacingStageEngine
{
    public function __construct(
        private StageRoster $roster,
        private StageRoundWriter $writer,
        private StageRankingFactory $rankingFactory,
        private KnockoutDraw $draw,
        private KnockoutPlaces $places,
        private PlayoffSeeding $seeding,
    ) {
    }

    public function supports(TournamentSystem $system): bool
    {
        return $system === TournamentSystem::KNOCKOUT;
    }

    public function start(TournamentStage $stage): void
    {
        $this->generateNext($stage);
    }

    public function generateNext(TournamentStage $stage): void
    {
        $days = $this->writer->days($stage);
        $teams = $this->roster->teams($stage);
        if ($days === []) {
            $order = $this->roster->bracketIds($stage);
            $first = $this->draw->opening($order);
            $this->writer->persist(
                $stage,
                $teams,
                1,
                $first['pairs'],
                $first['byes'],
                [],
                $order,
                'ko-1',
                null,
                null,
                $this->roundName(count($first['pairs']), count($first['byes'])),
            );

            return;
        }
        $this->writer->assertCurrentRoundScored($stage);
        $last = $days[array_key_last($days)];
        $winners = $this->writer->winners($last);
        if ($winners === null) {
            throw new TournamentRuleException('round_not_ready', 'Score every match of the current round before generating the next one.', 422);
        }
        $advancers = count($days) === 1
            ? $this->draw->advanceOpening($this->draw->opening($this->roster->bracketIds($stage))['slots'], $winners)
            : $this->draw->advancers($winners, $last->getByeTeamIds());
        if (count($advancers) < 2) {
            throw new TournamentRuleException('tournament_complete', 'The knockout bracket is complete.', 422);
        }
        if ($this->isFinalDay($last)) {
            throw new TournamentRuleException('tournament_complete', 'The knockout bracket is complete.', 422);
        }
        $next = $this->draw->firstRound($advancers);
        $round = $this->roundName(count($next['pairs']), count($next['byes']));
        $day = $this->writer->persist(
            $stage,
            $teams,
            count($days) + 1,
            $next['pairs'],
            $next['byes'],
            [],
            $advancers,
            'ko-'.(count($days) + 1),
            null,
            null,
            $round,
        );
        $this->appendThirdPlace($stage, $day, $last, $teams, $round);
    }

    public function isComplete(TournamentStage $stage): bool
    {
        $days = $this->writer->days($stage);
        if ($days === []) {
            return false;
        }
        $last = $days[array_key_last($days)];
        $winners = $this->writer->winners($last);
        if ($winners === null) {
            return false;
        }
        if ($this->isFinalDay($last)) {
            return true;
        }

        return count($this->draw->advancers($winners, $last->getByeTeamIds())) < 2;
    }

    public function places(TournamentStage $stage): array
    {
        $ids = $this->roster->seededIds($stage);
        $rounds = [];
        $thirdPlace = null;
        foreach ($this->writer->days($stage) as $day) {
            $bracket = [];
            foreach ($this->writer->orderedMatches($day) as $match) {
                $winner = $match->winnerTeam();
                $home = $match->getTeam1();
                $away = $match->getTeam2();
                if ($match->getPlayoffRound() === TournamentPlayoffRound::THIRD_PLACE) {
                    if ($winner !== null && $home !== null && $away !== null) {
                        $loser = $winner->getId() === $home->getId() ? $away : $home;
                        $thirdPlace = ['winner' => (int) $winner->getId(), 'loser' => (int) $loser->getId()];
                    }
                    continue;
                }
                if ($winner === null || $home === null || $away === null) {
                    $bracket = null;
                    break;
                }
                $loser = $winner->getId() === $home->getId() ? $away : $home;
                $bracket[] = ['winner' => (int) $winner->getId(), 'loser' => (int) $loser->getId()];
            }
            if ($bracket === null) {
                break;
            }
            if ($bracket !== []) {
                $rounds[] = $bracket;
            }
        }
        $places = $this->places->places($ids, $rounds);
        if ($thirdPlace !== null) {
            $places[$thirdPlace['winner']] = 3;
            $places[$thirdPlace['loser']] = 4;
        }

        return $places;
    }

    public function ranking(TournamentStage $stage): TournamentRankingResponse
    {
        $ids = $this->roster->seededIds($stage);
        $places = $this->places($stage);
        $rows = [];
        foreach ($ids as $teamId) {
            $rows[] = [
                'teamId' => $teamId,
                'wins' => 0,
                'losses' => isset($places[$teamId]) && $places[$teamId] !== 1 ? 1 : 0,
                'played' => 0,
                'qualified' => ($places[$teamId] ?? 99) === 1,
            ];
        }
        usort($rows, static function (array $left, array $right) use ($places): int {
            return ($places[$left['teamId']] ?? 999) <=> ($places[$right['teamId']] ?? 999);
        });

        return $this->rankingFactory->build($stage, $rows);
    }

    public function qualified(TournamentStage $stage): array
    {
        $ranking = $this->ranking($stage);
        $qualified = [];
        foreach ($ranking->rows as $index => $row) {
            $qualified[] = ['teamId' => $row->teamId, 'seedRank' => $index + 1, 'groupNumber' => 1];
        }

        return $qualified;
    }

    private function roundName(int $pairCount, int $byeCount): ?TournamentPlayoffRound
    {
        if ($pairCount === 1 && $byeCount === 0) {
            return TournamentPlayoffRound::FINAL;
        }

        return $this->seeding->roundName($pairCount);
    }

    private function isFinalDay(TournamentDay $day): bool
    {
        return $day->getPlayoffRound() === TournamentPlayoffRound::FINAL && $day->getByeTeamIds() === [];
    }

    /**
     * @param array<int, TournamentTeam> $teams
     */
    private function appendThirdPlace(
        TournamentStage $stage,
        TournamentDay $day,
        TournamentDay $previous,
        array $teams,
        ?TournamentPlayoffRound $round,
    ): void {
        if ($round !== TournamentPlayoffRound::FINAL || !$stage->boolSetting('thirdPlaceMatch')) {
            return;
        }
        $losers = [];
        foreach ($this->writer->orderedMatches($previous) as $match) {
            $winner = $match->winnerTeam();
            $home = $match->getTeam1();
            $away = $match->getTeam2();
            if ($winner === null || $home === null || $away === null) {
                return;
            }
            $losers[] = (int) ($winner->getId() === $home->getId() ? $away->getId() : $home->getId());
        }
        if (count($losers) !== 2) {
            return;
        }
        $this->writer->appendMatch($day, $teams, $losers[0], $losers[1], TournamentPlayoffRound::THIRD_PLACE, 2);
    }
}
