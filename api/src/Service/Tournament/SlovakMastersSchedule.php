<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Entity\Tournament;
use App\Entity\TournamentDay;
use App\Entity\TournamentMatch;
use App\Entity\TournamentSlovakSlot;
use App\Entity\TournamentTeam;
use App\Enum\SlovakDistribution;
use App\Enum\TournamentDayPhase;
use App\Enum\TournamentFormat;
use App\Enum\TournamentMatchPhase;
use App\Enum\TournamentPlayoffRound;
use App\Repository\TournamentDayRepository;
use App\Repository\TournamentMatchRepository;
use App\Repository\TournamentSlovakSlotRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Group schedule and knockout for Slovak Masters only.
 * The whole group phase is written once. Later calls never replace those matches.
 */
final class SlovakMastersSchedule
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TournamentDayRepository $days,
        private TournamentMatchRepository $matches,
        private TournamentSlovakSlotRepository $slots,
        private TournamentLaneCatalog $lanes,
        private SlovakMastersDistribution $distribution,
        private SlovakMastersRoundRobin $roundRobin,
        private SlovakMastersRanking $ranking,
        private SlovakMastersBracket $bracket,
        private PlayoffSeeding $playoffSeeding,
    ) {
    }

    /**
     * @param array<int, TournamentTeam> $teams
     */
    public function generate(Tournament $tournament, array $teams): void
    {
        $this->assertFormat($tournament);
        $settings = $this->settings($tournament);
        if (count($teams) !== $settings->groupCount * $settings->teamsPerGroup) {
            throw new TournamentRuleException(
                'slovak_team_count',
                'The number of teams must match the groups configured for this tournament.',
                422,
            );
        }
        $slots = $this->slots->findForTournament($tournament);
        if ($slots === []) {
            $slots = $this->assign($tournament, $teams, $settings);
        }
        $groupDays = $this->daysFor($tournament, 'slovak-rr');
        if (count($groupDays) < $this->roundRobin->roundCount($settings->teamsPerGroup)) {
            if ($groupDays !== []) {
                throw new TournamentRuleException('conflict', 'The group rounds are already started. Nothing was saved.', 409);
            }
            $this->writeGroupRounds($tournament, $teams, $slots);

            return;
        }
        $this->writeKnockout($tournament, $teams, $slots, $settings);
    }

    public function isExhausted(Tournament $tournament): bool
    {
        if ($tournament->getFormat() !== TournamentFormat::SLOVAK_MASTERS) {
            return false;
        }
        $final = $this->dayWithRound($tournament, TournamentPlayoffRound::FINAL);
        if (!$final instanceof TournamentDay || $this->winners($final) === null) {
            return false;
        }
        $qualified = ($tournament->getSlovakGroupCount() ?? 0) * ($tournament->getSlovakQualifiersPerGroup() ?? 0);
        if ($qualified < 4) {
            return true;
        }
        $third = $this->dayWithRound($tournament, TournamentPlayoffRound::THIRD_PLACE);

        return $third instanceof TournamentDay && $this->winners($third) !== null;
    }

    /**
     * @param array<int, TournamentTeam> $teams
     * @return list<TournamentSlovakSlot>
     */
    private function assign(Tournament $tournament, array $teams, SlovakMastersSettings $settings): array
    {
        $entries = [];
        foreach ($teams as $team) {
            $entries[] = [
                'id' => (int) $team->getId(),
                'seeding' => $team->getSeedingWeight() ?? 0,
                'registeredAt' => $team->getCreatedAt()->getTimestamp(),
            ];
        }
        $seeded = $this->distribution->rankIds($entries);
        $groups = $settings->distribution === SlovakDistribution::FIXED_SEEDING
            ? $this->distribution->snake($seeded, $settings->groupCount)
            : $this->distribution->deal($this->distribution->shuffled($seeded), $settings->groupCount);
        $tieBreak = [];
        foreach ($this->distribution->shuffled($seeded) as $index => $teamId) {
            $tieBreak[$teamId] = $index + 1;
        }
        $seedRank = [];
        foreach ($seeded as $index => $teamId) {
            $seedRank[$teamId] = $index + 1;
        }
        $slots = [];
        foreach ($groups as $groupNumber => $teamIds) {
            foreach ($teamIds as $teamId) {
                $slot = new TournamentSlovakSlot(
                    $tournament,
                    $teams[$teamId],
                    $groupNumber,
                    $seedRank[$teamId],
                    $tieBreak[$teamId],
                );
                $this->entityManager->persist($slot);
                $slots[] = $slot;
            }
        }

        return $slots;
    }

    /**
     * @param array<int, TournamentTeam> $teams
     * @param list<TournamentSlovakSlot> $slots
     */
    private function writeGroupRounds(Tournament $tournament, array $teams, array $slots): void
    {
        $byGroup = [];
        foreach ($slots as $slot) {
            $byGroup[$slot->getGroupNumber()][] = (int) $slot->getTeam()->getId();
        }
        ksort($byGroup);
        $rounds = [];
        foreach ($byGroup as $teamIds) {
            foreach ($this->roundRobin->rounds($teamIds) as $index => $round) {
                $rounds[$index]['pairs'] = [...($rounds[$index]['pairs'] ?? []), ...$round['pairs']];
                $rounds[$index]['byes'] = [...($rounds[$index]['byes'] ?? []), ...$round['byes']];
            }
        }
        $seen = [];
        foreach ($rounds as $round) {
            foreach ($round['pairs'] as [$home, $away]) {
                $key = min($home, $away).'-'.max($home, $away);
                if ($home === $away || isset($seen[$key])) {
                    throw new TournamentRuleException('duplicate_pairing', 'A group match would be played twice. Nothing was saved.', 409);
                }
                $seen[$key] = true;
            }
        }
        foreach ($rounds as $index => $round) {
            $this->persist(
                $tournament,
                $teams,
                TournamentDayPhase::GROUP,
                $index + 1,
                $round['pairs'],
                $round['byes'],
                'slovak-rr',
                null,
            );
        }
    }

    /**
     * @param array<int, TournamentTeam> $teams
     * @param list<TournamentSlovakSlot> $slots
     */
    private function writeKnockout(Tournament $tournament, array $teams, array $slots, SlovakMastersSettings $settings): void
    {
        $qualified = $this->qualifiedByGroup($tournament, $slots, $settings->qualifiersPerGroup);
        $main = $this->mainKnockoutDays($tournament);
        if ($main === []) {
            $pairs = $this->bracket->firstRoundPairs($qualified);
            $this->persist(
                $tournament,
                $teams,
                TournamentDayPhase::KNOCKOUT,
                $this->days->nextNumber($tournament, TournamentDayPhase::KNOCKOUT),
                $pairs,
                [],
                'slovak-ko',
                $this->playoffSeeding->roundName(count($pairs)),
            );

            return;
        }
        $last = $main[array_key_last($main)];
        $winners = $this->winners($last);
        if ($winners === null) {
            throw new TournamentRuleException('round_not_ready', 'Score every match of the current round before generating the next one.', 422);
        }
        if (count($winners) < 2) {
            $this->assertPodiumReady($tournament, $settings);
            throw new TournamentRuleException('tournament_complete', 'The knockout bracket is complete.', 422);
        }
        if (count($winners) === 2 && count($this->matches->findForDay($last)) === 2) {
            if ($this->dayWithRound($tournament, TournamentPlayoffRound::FINAL) instanceof TournamentDay) {
                throw new TournamentRuleException('conflict', 'The final is already generated. Nothing was saved.', 409);
            }
            $outcomes = $this->outcomes($last);
            $number = $this->days->nextNumber($tournament, TournamentDayPhase::KNOCKOUT);
            $this->persist(
                $tournament,
                $teams,
                TournamentDayPhase::KNOCKOUT,
                $number,
                [[$outcomes[0]['winner'], $outcomes[1]['winner']]],
                [],
                'slovak-ko',
                TournamentPlayoffRound::FINAL,
            );
            $this->persist(
                $tournament,
                $teams,
                TournamentDayPhase::KNOCKOUT,
                $number + 1,
                [[$outcomes[0]['loser'], $outcomes[1]['loser']]],
                [],
                'slovak-third',
                TournamentPlayoffRound::THIRD_PLACE,
            );

            return;
        }
        $pairs = [];
        for ($index = 0; $index < count($winners); $index += 2) {
            $pairs[] = [$winners[$index], $winners[$index + 1]];
        }
        $this->persist(
            $tournament,
            $teams,
            TournamentDayPhase::KNOCKOUT,
            $this->days->nextNumber($tournament, TournamentDayPhase::KNOCKOUT),
            $pairs,
            [],
            'slovak-ko',
            $this->playoffSeeding->roundName(count($pairs)),
        );
    }

    private function assertPodiumReady(Tournament $tournament, SlovakMastersSettings $settings): void
    {
        if ($settings->qualifiedCount() < 4) {
            return;
        }
        $third = $this->dayWithRound($tournament, TournamentPlayoffRound::THIRD_PLACE);
        if (!$third instanceof TournamentDay || $this->winners($third) === null) {
            throw new TournamentRuleException('round_not_ready', 'Score the final and the third-place match before closing the bracket.', 422);
        }
    }

    /**
     * @param list<TournamentSlovakSlot> $slots
     * @return list<list<int>>
     */
    private function qualifiedByGroup(Tournament $tournament, array $slots, int $qualifiersPerGroup): array
    {
        $byGroup = [];
        $tieBreak = [];
        foreach ($slots as $slot) {
            $teamId = (int) $slot->getTeam()->getId();
            $byGroup[$slot->getGroupNumber()][] = $teamId;
            $tieBreak[$teamId] = $slot->getTieBreakOrder();
        }
        ksort($byGroup);
        $matchesByGroup = [];
        foreach ($this->daysFor($tournament, 'slovak-rr') as $day) {
            foreach ($this->matches->findForDay($day) as $match) {
                $home = $match->getTeam1();
                $away = $match->getTeam2();
                if ($home === null || $away === null || !$match->hasScore()) {
                    throw new TournamentRuleException('round_not_ready', 'Score every group match before generating the knockout.', 422);
                }
                $homeId = (int) $home->getId();
                $groupNumber = $this->groupNumberOf($byGroup, $homeId);
                $matchesByGroup[$groupNumber][] = [$homeId, (int) $away->getId(), (int) $match->getScore1(), (int) $match->getScore2()];
            }
        }
        $qualified = [];
        foreach ($byGroup as $groupNumber => $teamIds) {
            $rows = $this->ranking->rank($teamIds, $matchesByGroup[$groupNumber] ?? [], $tieBreak);
            if (count($rows) < $qualifiersPerGroup) {
                throw new TournamentRuleException('round_not_ready', 'Score every group match before generating the knockout.', 422);
            }
            $ids = [];
            foreach (array_slice($rows, 0, $qualifiersPerGroup) as $row) {
                $ids[] = $row['teamId'];
            }
            $qualified[] = $ids;
        }

        return $qualified;
    }

    /**
     * @param array<int, list<int>> $byGroup
     */
    private function groupNumberOf(array $byGroup, int $teamId): int
    {
        foreach ($byGroup as $groupNumber => $teamIds) {
            if (in_array($teamId, $teamIds, true)) {
                return $groupNumber;
            }
        }

        throw new TournamentRuleException('unknown_team', 'A group match refers to a team outside the groups.', 422);
    }

    /**
     * @param array<int, TournamentTeam> $teams
     * @param list<array{0: int, 1: int}> $pairs
     * @param list<int> $byeTeamIds
     */
    private function persist(
        Tournament $tournament,
        array $teams,
        TournamentDayPhase $phase,
        int $number,
        array $pairs,
        array $byeTeamIds,
        string $bracketKey,
        ?TournamentPlayoffRound $round,
    ): void {
        if ($pairs === []) {
            throw new TournamentRuleException('not_enough_teams', 'This round has no match to generate.', 422);
        }
        $usable = $this->lanes->usableLaneNumbers($tournament->getNumberOfLanes(), $tournament->getExcludedLaneNumbers());
        if ($usable === []) {
            throw new TournamentRuleException('not_enough_lanes', 'There is no available lane.', 422);
        }
        $day = new TournamentDay($tournament, $number, $phase, $tournament->getExcludedLaneNumbers(), $round);
        $day->configureRound($byeTeamIds, [], [], $bracketKey, null, null);
        $this->entityManager->persist($day);
        $laneCount = count($usable);
        $drawnLanes = $this->distribution->lanesForMatches($usable, count($pairs));
        foreach ($pairs as $index => [$homeId, $awayId]) {
            if ($homeId === $awayId || !isset($teams[$homeId], $teams[$awayId])) {
                throw new TournamentRuleException('invalid_settings', 'A match needs two different teams.', 422);
            }
            $match = new TournamentMatch($day, $drawnLanes[$index], TournamentMatchPhase::KNOCKOUT, false, $round, $index + 1);
            $match->setWave(intdiv($index, $laneCount) + 1);
            $match->assignSides($teams[$homeId], $teams[$awayId], null, null);
            $this->entityManager->persist($match);
        }
    }

    /**
     * @return list<TournamentDay>
     */
    private function daysFor(Tournament $tournament, string $bracketKey): array
    {
        $days = [];
        foreach ($this->days->findForTournament($tournament) as $day) {
            if ($day->getBracketKey() === $bracketKey) {
                $days[] = $day;
            }
        }
        usort($days, static fn (TournamentDay $left, TournamentDay $right): int => $left->getNumber() <=> $right->getNumber());

        return $days;
    }

    /**
     * @return list<TournamentDay>
     */
    private function mainKnockoutDays(Tournament $tournament): array
    {
        $days = [];
        foreach ($this->daysFor($tournament, 'slovak-ko') as $day) {
            if ($day->getPlayoffRound() !== TournamentPlayoffRound::THIRD_PLACE) {
                $days[] = $day;
            }
        }

        return $days;
    }

    private function dayWithRound(Tournament $tournament, TournamentPlayoffRound $round): ?TournamentDay
    {
        foreach ($this->days->findForTournament($tournament) as $day) {
            if ($day->getPlayoffRound() === $round && str_starts_with((string) $day->getBracketKey(), 'slovak')) {
                return $day;
            }
        }

        return null;
    }

    /**
     * @return list<int>|null
     */
    private function winners(TournamentDay $day): ?array
    {
        $winners = [];
        foreach ($this->orderedMatches($day) as $match) {
            $winner = $match->winnerTeam();
            if ($winner === null) {
                return null;
            }
            $winners[] = (int) $winner->getId();
        }

        return $winners;
    }

    /**
     * @return list<array{winner: int, loser: int}>
     */
    private function outcomes(TournamentDay $day): array
    {
        $outcomes = [];
        foreach ($this->orderedMatches($day) as $match) {
            $winner = $match->winnerTeam();
            $home = $match->getTeam1();
            $away = $match->getTeam2();
            if ($winner === null || $home === null || $away === null) {
                throw new TournamentRuleException('round_not_ready', 'Score every semi-final before generating the final.', 422);
            }
            $loser = $winner->getId() === $home->getId() ? $away : $home;
            $outcomes[] = ['winner' => (int) $winner->getId(), 'loser' => (int) $loser->getId()];
        }

        return $outcomes;
    }

    /**
     * @return list<TournamentMatch>
     */
    private function orderedMatches(TournamentDay $day): array
    {
        $matches = $this->matches->findForDay($day);
        usort($matches, static fn (TournamentMatch $left, TournamentMatch $right): int => ($left->getPlayoffSlot() ?? 0) <=> ($right->getPlayoffSlot() ?? 0));

        return $matches;
    }

    private function settings(Tournament $tournament): SlovakMastersSettings
    {
        return SlovakMastersSettings::parse(
            $tournament->getSlovakGroupCount() ?? 0,
            $tournament->getSlovakTeamsPerGroup() ?? 0,
            $tournament->getSlovakQualifiersPerGroup() ?? 0,
            $tournament->getSlovakDistribution() ?? '',
        );
    }

    private function assertFormat(Tournament $tournament): void
    {
        if ($tournament->getFormat() !== TournamentFormat::SLOVAK_MASTERS) {
            throw new TournamentRuleException('format_not_ready', 'This format keeps its own generation.', 422);
        }
    }
}
