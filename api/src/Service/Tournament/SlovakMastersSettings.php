<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Enum\SlovakDistribution;

/**
 * Coherence limits for a Slovak Masters draw.
 * The knockout size stays inside the rounds the application already knows: 2, 4, 8, 16 or 32.
 */
final class SlovakMastersSettings
{
    public function __construct(
        public int $groupCount,
        public int $teamsPerGroup,
        public int $qualifiersPerGroup,
        public SlovakDistribution $distribution,
    ) {
    }

    public static function parse(
        int $groupCount,
        int $teamsPerGroup,
        int $qualifiersPerGroup,
        string $distribution,
    ): self {
        $method = SlovakDistribution::tryFrom($distribution);
        $qualified = $groupCount * $qualifiersPerGroup;
        $powerOfTwo = $qualified >= 2 && $qualified <= 32 && ($qualified & ($qualified - 1)) === 0;
        if (
            !$method instanceof SlovakDistribution
            || $groupCount < 1
            || $groupCount > 16
            || $teamsPerGroup < 2
            || $teamsPerGroup > 16
            || $qualifiersPerGroup < 1
            || $qualifiersPerGroup >= $teamsPerGroup
            || !$powerOfTwo
        ) {
            throw new TournamentRuleException(
                'invalid_slovak_settings',
                'Slovak Masters needs 1 to 16 groups, 2 to 16 teams per group, fewer qualifiers than teams, and 2, 4, 8, 16 or 32 qualified teams in total.',
                422,
            );
        }

        return new self($groupCount, $teamsPerGroup, $qualifiersPerGroup, $method);
    }

    public function qualifiedCount(): int
    {
        return $this->groupCount * $this->qualifiersPerGroup;
    }
}
