<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Entity\Tournament;
use App\Entity\TournamentDay;
use App\Entity\TournamentMatch;
use App\Enum\TournamentDayPhase;
use App\Enum\TournamentFormat;
use App\Repository\TournamentDayRepository;
use App\Repository\TournamentMatchRepository;

/**
 * True when generating another round would be refused because the format is finished.
 * Missing scores do not count: the next round can still be generated once they are entered.
 */
final class TournamentRoundCompletion
{
    public function __construct(
        private TournamentDayRepository $days,
        private TournamentMatchRepository $matches,
        private KnockoutDraw $knockoutDraw,
        private FullRankingRound $fullRanking,
        private SlovakMastersSchedule $slovak,
        private SuperMeleeSchedule $melee,
    ) {
    }

    public function isExhausted(Tournament $tournament): bool
    {
        return match ($tournament->getFormat()) {
            TournamentFormat::IBA_SWISS => $this->swissRoundsExhausted($tournament),
            TournamentFormat::SWISS_PLAYOFFS => $this->swissPlayoffsExhausted($tournament),
            TournamentFormat::KNOCKOUT => $this->knockoutExhausted($tournament),
            TournamentFormat::MASTERS => $this->mastersExhausted($tournament),
            TournamentFormat::SLOVAK_MASTERS => $this->slovak->isExhausted($tournament),
            TournamentFormat::KNOCKOUT_FULL_RANKING => $this->fullRankingExhausted($tournament),
            TournamentFormat::CHAMPIONSHIP_SINGLE_PLAYOFFS_8 => false,
            TournamentFormat::SUPER_MELEE => $this->melee->isExhausted($tournament),
        };
    }

    private function swissRoundsExhausted(Tournament $tournament): bool
    {
        $planned = $tournament->getSwissRounds();
        $swissDays = $this->daysFor($tournament, TournamentDayPhase::SWISS);
        if ($planned === null || count($swissDays) < $planned) {
            return false;
        }

        return $this->everyRoundScored($swissDays);
    }

    private function swissPlayoffsExhausted(Tournament $tournament): bool
    {
        if (!$this->swissRoundsExhausted($tournament)) {
            return false;
        }
        $playoffDays = $this->daysFor($tournament, TournamentDayPhase::PLAYOFF);
        if ($playoffDays === []) {
            return false;
        }
        $winners = $this->winnersInSlotOrder($this->matches->findForDay($playoffDays[array_key_last($playoffDays)]));

        return $winners !== null && count($winners) < 2;
    }

    private function knockoutExhausted(Tournament $tournament): bool
    {
        $knockoutDays = $this->daysFor($tournament, TournamentDayPhase::KNOCKOUT);
        if ($knockoutDays === []) {
            return false;
        }
        $last = $knockoutDays[array_key_last($knockoutDays)];
        $winners = $this->winnersInSlotOrder($this->matches->findForDay($last));
        if ($winners === null) {
            return false;
        }

        return count($this->knockoutDraw->advancers($winners, $last->getByeTeamIds())) < 2;
    }

    private function mastersExhausted(Tournament $tournament): bool
    {
        if (count($this->daysFor($tournament, TournamentDayPhase::GROUP)) < 3) {
            return false;
        }

        return $this->knockoutExhausted($tournament);
    }

    private function fullRankingExhausted(Tournament $tournament): bool
    {
        $days = [];
        foreach ($this->daysFor($tournament, TournamentDayPhase::KNOCKOUT) as $day) {
            $key = $day->getBracketKey();
            if ($key !== null) {
                $days[$key] = $day;
            }
        }
        if (!isset($days['R'])) {
            return false;
        }

        return $this->fullRankingComplete($days, 'R', $days['R']->getDrawOrder(), 1);
    }

    /**
     * @param array<string, TournamentDay> $days
     * @param list<int> $teamIds
     */
    private function fullRankingComplete(array $days, string $key, array $teamIds, int $rankFrom): bool
    {
        if (count($teamIds) < 2) {
            return true;
        }
        $day = $days[$key] ?? null;
        if (!$day instanceof TournamentDay) {
            return false;
        }
        $winners = $this->winnersInSlotOrder($this->matches->findForDay($day));
        if ($winners === null) {
            return false;
        }
        $split = $this->fullRanking->split($day->getDrawOrder(), $winners, $day->getRankFrom() ?? $rankFrom);

        return $this->fullRankingComplete($days, $key.'/W', $split['upper'], $split['upperFrom'])
            && $this->fullRankingComplete($days, $key.'/L', $split['lower'], $split['lowerFrom']);
    }

    /**
     * @param list<TournamentDay> $days
     */
    private function everyRoundScored(array $days): bool
    {
        foreach ($days as $day) {
            if ($this->winnersInSlotOrder($this->matches->findForDay($day)) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<TournamentMatch> $matches
     * @return list<int>|null
     */
    private function winnersInSlotOrder(array $matches): ?array
    {
        usort($matches, static fn (TournamentMatch $left, TournamentMatch $right): int => ($left->getPlayoffSlot() ?? 0) <=> ($right->getPlayoffSlot() ?? 0));
        $winners = [];
        foreach ($matches as $match) {
            $winner = $match->winnerTeam();
            if ($winner === null) {
                return null;
            }
            $winners[] = (int) $winner->getId();
        }

        return $winners;
    }

    /**
     * @return list<TournamentDay>
     */
    private function daysFor(Tournament $tournament, TournamentDayPhase $phase): array
    {
        $days = [];
        foreach ($this->days->findForTournament($tournament) as $day) {
            if ($day->getPhase() === $phase) {
                $days[] = $day;
            }
        }
        usort($days, static fn (TournamentDay $left, TournamentDay $right): int => $left->getNumber() <=> $right->getNumber());

        return $days;
    }
}
