<?php

declare(strict_types=1);

namespace App\Service\Tournament;

/**
 * First knockout round.
 * One group uses the usual 1-versus-last seeding.
 * Several groups place each finishing place into the bracket so that,
 * when there is room, two teams from the same group stay out of the same half
 * and do not meet in the first round. Group number is only a stable slot, not a sporting rank.
 */
final class SlovakMastersBracket
{
    private PlayoffSeeding $seeding;

    public function __construct()
    {
        $this->seeding = new PlayoffSeeding();
    }

    /**
     * @param list<list<int>> $qualifiedByGroup best place first in each group
     * @return list<array{0: int, 1: int}>
     */
    public function firstRoundPairs(array $qualifiedByGroup): array
    {
        return $this->seeding->pairs($this->seedList($qualifiedByGroup));
    }

    /**
     * @param list<list<int>> $qualifiedByGroup
     * @return list<int> seed 1 first
     */
    public function seedList(array $qualifiedByGroup): array
    {
        $groups = array_values($qualifiedByGroup);
        $groupCount = count($groups);
        if ($groupCount === 0 || $groups[0] === []) {
            return [];
        }
        if ($groupCount === 1) {
            return $groups[0];
        }

        $perGroup = count($groups[0]);
        $size = $groupCount * $perGroup;
        $seeds = array_fill(1, $size, null);
        $teamGroup = [];
        for ($group = 0; $group < $groupCount; ++$group) {
            $seeds[$group + 1] = $groups[$group][0];
            $teamGroup[$groups[$group][0]] = $group;
        }
        $used = [];
        for ($seed = 1; $seed <= $groupCount; ++$seed) {
            $used[$seed] = true;
        }
        $halves = $this->halves($size);
        $opponents = $this->firstRoundOpponents($size);
        for ($place = 1; $place < $perGroup; ++$place) {
            for ($group = 0; $group < $groupCount; ++$group) {
                $teamId = $groups[$group][$place];
                $teamGroup[$teamId] = $group;
                $chosen = $this->chooseSeed($group, $size, $used, $seeds, $teamGroup, $halves, $opponents);
                $seeds[$chosen] = $teamId;
                $used[$chosen] = true;
            }
        }

        $list = [];
        for ($seed = 1; $seed <= $size; ++$seed) {
            $teamId = $seeds[$seed];
            if ($teamId === null) {
                throw new TournamentRuleException('invalid_slovak_settings', 'The knockout bracket could not be filled.', 422);
            }
            $list[] = $teamId;
        }

        return $list;
    }

    /**
     * @param array<int, true> $used
     * @param array<int, int|null> $seeds
     * @param array<int, int> $teamGroup
     * @param array<int, int> $halves
     * @param array<int, int> $opponents
     */
    private function chooseSeed(
        int $group,
        int $size,
        array $used,
        array $seeds,
        array $teamGroup,
        array $halves,
        array $opponents,
    ): int {
        $chosen = 0;
        $best = null;
        for ($seed = 1; $seed <= $size; ++$seed) {
            if (isset($used[$seed])) {
                continue;
            }
            $score = $this->placementScore($group, $seed, $seeds, $teamGroup, $halves, $opponents);
            if ($best === null || $score > $best) {
                $best = $score;
                $chosen = $seed;
            }
        }

        return $chosen;
    }

    /**
     * @param array<int, int|null> $seeds
     * @param array<int, int> $teamGroup
     * @param array<int, int> $halves
     * @param array<int, int> $opponents
     */
    private function placementScore(
        int $group,
        int $seed,
        array $seeds,
        array $teamGroup,
        array $halves,
        array $opponents,
    ): int {
        $score = 0;
        $sameHalf = false;
        foreach ($seeds as $otherSeed => $teamId) {
            if ($teamId === null) {
                continue;
            }
            if (($teamGroup[$teamId] ?? -1) === $group && $halves[$otherSeed] === $halves[$seed]) {
                $sameHalf = true;
            }
        }
        if (!$sameHalf) {
            $score += 100;
        }
        $opponentSeed = $opponents[$seed] ?? null;
        $opponent = $opponentSeed === null ? null : ($seeds[$opponentSeed] ?? null);
        if ($opponent === null || ($teamGroup[$opponent] ?? -1) !== $group) {
            $score += 50;
        }

        return $score;
    }

    /**
     * @return array<int, int> seed => half 0 or 1
     */
    private function halves(int $size): array
    {
        $order = $this->seeding->seedOrder($size);
        $halves = [];
        $pairCount = intdiv($size, 2);
        $mid = intdiv($pairCount, 2);
        for ($index = 0; $index < $size; $index += 2) {
            $side = intdiv($index, 2) < $mid ? 0 : 1;
            $halves[$order[$index]] = $side;
            $halves[$order[$index + 1]] = $side;
        }

        return $halves;
    }

    /**
     * @return array<int, int>
     */
    private function firstRoundOpponents(int $size): array
    {
        $order = $this->seeding->seedOrder($size);
        $opponents = [];
        for ($index = 0; $index < $size; $index += 2) {
            $opponents[$order[$index]] = $order[$index + 1];
            $opponents[$order[$index + 1]] = $order[$index];
        }

        return $opponents;
    }
}
