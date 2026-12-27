<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Enum\StageDistribution;
use App\Enum\SwissTieBreak;
use App\Enum\TournamentSystem;
use App\Service\Tournament\TournamentRuleException;

final class StageSettings
{
    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public function normalize(TournamentSystem $system, array $raw, bool $hasNext): array
    {
        return match ($system) {
            TournamentSystem::SWISS => $this->swiss($raw, $hasNext),
            TournamentSystem::ROUND_ROBIN => $this->roundRobin($raw, $hasNext),
            TournamentSystem::DOUBLE_ELIM_POOLS => $this->pools($raw, $hasNext),
            TournamentSystem::MELEE => $this->melee($raw, false),
            TournamentSystem::SUPER_MELEE => $this->melee($raw, true),
            TournamentSystem::KNOCKOUT => ['thirdPlaceMatch' => $this->bool($raw, 'thirdPlaceMatch')],
            TournamentSystem::DOUBLE_ELIMINATION, TournamentSystem::ABCD => [],
        };
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private function swiss(array $raw, bool $hasNext): array
    {
        $rounds = $this->int($raw, 'rounds');
        if ($rounds < 1 || $rounds > 20) {
            throw new TournamentRuleException('invalid_swiss_rounds', 'The number of Swiss rounds must be between 1 and 20.', 422);
        }
        $tieBreak = SwissTieBreak::tryFrom($this->string($raw, 'tieBreak', SwissTieBreak::BUCHHOLZ->value));
        if (!$tieBreak instanceof SwissTieBreak) {
            throw new TournamentRuleException('invalid_tie_break', 'The Swiss tie-break is unknown.', 422);
        }
        $settings = ['rounds' => $rounds, 'tieBreak' => $tieBreak->value];
        if ($hasNext) {
            $qualifiers = $this->int($raw, 'qualifiers');
            if ($qualifiers < 2) {
                throw new TournamentRuleException('invalid_qualifiers', 'At least two teams must qualify.', 422);
            }
            $settings['qualifiers'] = $qualifiers;
        }

        return $settings;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private function roundRobin(array $raw, bool $hasNext): array
    {
        $groupCount = $this->int($raw, 'groupCount', 1);
        if ($groupCount < 1 || $groupCount > 16) {
            throw new TournamentRuleException('invalid_groups', 'Round Robin needs 1 to 16 groups.', 422);
        }
        $distribution = StageDistribution::tryFrom($this->string($raw, 'distribution', StageDistribution::FIXED_SEEDING->value));
        if (!$distribution instanceof StageDistribution) {
            throw new TournamentRuleException('invalid_groups', 'The group distribution is unknown.', 422);
        }
        $settings = [
            'groupCount' => $groupCount,
            'distribution' => $distribution->value,
        ];
        if ($hasNext) {
            $qualifiers = $this->int($raw, 'qualifiersPerGroup');
            if ($qualifiers < 1 || $qualifiers > 15) {
                throw new TournamentRuleException('invalid_qualifiers', 'Each group needs at least one qualifier.', 422);
            }
            $settings['qualifiersPerGroup'] = $qualifiers;
        }

        return $settings;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private function pools(array $raw, bool $hasNext): array
    {
        $distribution = StageDistribution::tryFrom($this->string($raw, 'distribution', StageDistribution::FIXED_SEEDING->value));
        if (!$distribution instanceof StageDistribution) {
            throw new TournamentRuleException('invalid_groups', 'The group distribution is unknown.', 422);
        }
        $qualifiers = $hasNext ? $this->int($raw, 'qualifiersPerGroup') : 2;
        if ($qualifiers < 1 || $qualifiers > 3) {
            throw new TournamentRuleException('invalid_qualifiers', 'A pool of 4 qualifies 1, 2 or 3 teams.', 422);
        }

        return [
            'distribution' => $distribution->value,
            'qualifiersPerGroup' => $qualifiers,
        ];
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private function melee(array $raw, bool $withRounds): array
    {
        $teamSize = $this->int($raw, 'teamSize', 2);
        if ($teamSize !== 2 && $teamSize !== 3) {
            throw new TournamentRuleException('invalid_melee_size', 'Teams are doublette (2) or triplette (3).', 422);
        }
        $settings = ['teamSize' => $teamSize];
        if ($withRounds) {
            $rounds = $this->int($raw, 'rounds');
            if ($rounds < 1 || $rounds > 30) {
                throw new TournamentRuleException('invalid_melee_rounds', 'The number of rounds must be between 1 and 30.', 422);
            }
            $settings['rounds'] = $rounds;
        }

        return $settings;
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function bool(array $raw, string $key): bool
    {
        return filter_var($raw[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function int(array $raw, string $key, int $default = 0): int
    {
        $value = $raw[$key] ?? $default;

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function string(array $raw, string $key, string $default): string
    {
        $value = $raw[$key] ?? $default;

        return is_string($value) ? $value : $default;
    }
}
