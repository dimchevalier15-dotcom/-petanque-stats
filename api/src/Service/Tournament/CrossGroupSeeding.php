<?php

declare(strict_types=1);

namespace App\Service\Tournament;

/**
 * Places two qualifiers from each group so the two teams of one group
 * stay in opposite halves and do not meet before the final.
 */
final class CrossGroupSeeding
{
    public function __construct(
        private PlayoffSeeding $seeding = new PlayoffSeeding(),
        private KnockoutDraw $draw = new KnockoutDraw(),
    ) {
    }

    /**
     * @param list<list<int>> $groups each group is [winner, runner-up]
     * @return list<int> seed 1 first
     */
    public function order(array $groups): array
    {
        $groups = array_values($groups);
        $groupCount = count($groups);
        $teamCount = $groupCount * 2;
        $size = $this->draw->nextPowerOfTwo($teamCount);
        $halves = $this->halves($size);
        $opponents = $this->opponents($size);
        $seeds = array_fill(1, $teamCount, null);
        $teamGroup = [];
        for ($group = 0; $group < $groupCount; ++$group) {
            $seeds[$group + 1] = $groups[$group][0];
            $teamGroup[$groups[$group][0]] = $group;
        }
        $used = [];
        for ($seed = 1; $seed <= $groupCount; ++$seed) {
            $used[$seed] = true;
        }
        for ($group = 0; $group < $groupCount; ++$group) {
            $teamId = $groups[$group][1];
            $teamGroup[$teamId] = $group;
            $chosen = $this->chooseSeed($group, $teamCount, $used, $seeds, $teamGroup, $halves, $opponents);
            $seeds[$chosen] = $teamId;
            $used[$chosen] = true;
        }

        $ordered = [];
        for ($seed = 1; $seed <= $teamCount; ++$seed) {
            $ordered[] = $seeds[$seed];
        }

        return $ordered;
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
        int $teamCount,
        array $used,
        array $seeds,
        array $teamGroup,
        array $halves,
        array $opponents,
    ): int {
        $chosen = 0;
        $best = null;
        for ($seed = 1; $seed <= $teamCount; ++$seed) {
            if (isset($used[$seed])) {
                continue;
            }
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
            $opponentSeed = $opponents[$seed];
            $opponent = $opponentSeed <= $teamCount ? ($seeds[$opponentSeed] ?? null) : null;
            if ($opponent === null || ($teamGroup[$opponent] ?? -1) !== $group) {
                $score += 50;
            }
            if ($best === null || $score > $best) {
                $best = $score;
                $chosen = $seed;
            }
        }

        return $chosen;
    }

    /**
     * @return array<int, int>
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
    private function opponents(int $size): array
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
