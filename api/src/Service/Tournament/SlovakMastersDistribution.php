<?php

declare(strict_types=1);

namespace App\Service\Tournament;

/**
 * Group assignment for Slovak Masters.
 * Fixed seeding walks forward then backward through the groups (the 16-team table is that walk for two groups).
 * Equal weights keep registration order so the same list always produces the same groups.
 */
final class SlovakMastersDistribution
{
    /**
     * @param list<array{id: int, seeding: int, registeredAt: int}> $entries
     * @return list<int>
     */
    public function rankIds(array $entries): array
    {
        usort($entries, static function (array $left, array $right): int {
            return [
                -$left['seeding'],
                $left['registeredAt'],
                $left['id'],
            ] <=> [
                -$right['seeding'],
                $right['registeredAt'],
                $right['id'],
            ];
        });
        $ids = [];
        foreach ($entries as $entry) {
            $ids[] = $entry['id'];
        }

        return $ids;
    }

    /**
     * @param list<int> $seededTeamIds best seed first
     * @return array<int, list<int>> group number (from 1) => team ids in seed order
     */
    public function snake(array $seededTeamIds, int $groupCount): array
    {
        $groups = $this->emptyGroups($groupCount);
        foreach (array_values($seededTeamIds) as $index => $teamId) {
            $row = intdiv($index, $groupCount);
            $offset = $index % $groupCount;
            $group = ($row % 2 === 0) ? $offset + 1 : $groupCount - $offset;
            $groups[$group][] = $teamId;
        }

        return $groups;
    }

    /**
     * @param list<int> $teamIds
     * @return array<int, list<int>>
     */
    public function deal(array $teamIds, int $groupCount): array
    {
        $groups = $this->emptyGroups($groupCount);
        foreach (array_values($teamIds) as $index => $teamId) {
            $groups[($index % $groupCount) + 1][] = $teamId;
        }

        return $groups;
    }

    /**
     * One fresh draw per wave, so a lane is used at most once inside the same wave.
     *
     * @param list<int> $usableLaneNumbers
     * @return list<int>
     */
    public function lanesForMatches(array $usableLaneNumbers, int $matchCount): array
    {
        $usableLaneNumbers = array_values($usableLaneNumbers);
        $laneCount = count($usableLaneNumbers);
        if ($laneCount === 0 || $matchCount < 1) {
            return [];
        }
        $lanes = [];
        $deck = $usableLaneNumbers;
        for ($index = 0; $index < $matchCount; ++$index) {
            if ($index % $laneCount === 0) {
                $deck = $this->shuffled($usableLaneNumbers);
            }
            $lanes[] = $deck[$index % $laneCount];
        }

        return $lanes;
    }

    /**
     * @param list<int> $teamIds
     * @return list<int>
     */
    public function shuffled(array $teamIds): array
    {
        $teamIds = array_values($teamIds);
        for ($index = count($teamIds) - 1; $index > 0; --$index) {
            $swap = random_int(0, $index);
            [$teamIds[$index], $teamIds[$swap]] = [$teamIds[$swap], $teamIds[$index]];
        }

        return $teamIds;
    }

    /**
     * @return array<int, list<int>>
     */
    private function emptyGroups(int $groupCount): array
    {
        $groups = [];
        for ($group = 1; $group <= $groupCount; ++$group) {
            $groups[$group] = [];
        }

        return $groups;
    }
}
