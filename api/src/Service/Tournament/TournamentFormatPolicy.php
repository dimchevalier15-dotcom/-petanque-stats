<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Enum\TournamentFormat;

final class TournamentFormatPolicy
{
    public const CHAMPIONSHIP_PLAYOFF_QUALIFIERS = 8;

    public const SWISS_ROUNDS_MIN = 1;

    public const SWISS_ROUNDS_MAX = 20;

    /**
     * @var list<int>
     */
    public const PLAYOFF_QUALIFIERS = [2, 4, 8, 16, 32];

    public const MELEE_ROUNDS_MIN = 1;

    public const MELEE_ROUNDS_MAX = 30;

    /**
     * @var list<int>
     */
    public const MELEE_TEAM_SIZES = [2, 3];

    public function assertDrawsDisabled(bool $drawsAllowed): void
    {
        if ($drawsAllowed) {
            throw new TournamentRuleException('draws_not_allowed', 'Draws are not allowed.', 422);
        }
    }

    public function assertNoDrawPoints(int $pointsForDraw): void
    {
        if ($pointsForDraw !== 0) {
            throw new TournamentRuleException('invalid_settings', 'Draw points cannot be configured.', 422);
        }
    }

    public function swissRounds(TournamentFormat $format, ?int $swissRounds): ?int
    {
        if (!$format->usesSwissRounds()) {
            return null;
        }
        if ($swissRounds === null || $swissRounds < self::SWISS_ROUNDS_MIN || $swissRounds > self::SWISS_ROUNDS_MAX) {
            throw new TournamentRuleException(
                'invalid_swiss_rounds',
                sprintf('The number of Swiss rounds must be between %d and %d.', self::SWISS_ROUNDS_MIN, self::SWISS_ROUNDS_MAX),
                422,
            );
        }

        return $swissRounds;
    }

    public function playoffQualifiers(TournamentFormat $format, ?int $playoffQualifiers): ?int
    {
        if ($format === TournamentFormat::CHAMPIONSHIP_SINGLE_PLAYOFFS_8) {
            return self::CHAMPIONSHIP_PLAYOFF_QUALIFIERS;
        }
        if (!$format->choosesPlayoffQualifiers()) {
            return null;
        }
        if ($playoffQualifiers === null || !in_array($playoffQualifiers, self::PLAYOFF_QUALIFIERS, true)) {
            throw new TournamentRuleException(
                'invalid_playoff_qualifiers',
                'The number of playoff qualifiers must be 2, 4, 8, 16 or 32.',
                422,
            );
        }

        return $playoffQualifiers;
    }

    public function meleeTeamSize(int $minPlayers, int $maxPlayers): int
    {
        if ($minPlayers !== $maxPlayers || !in_array($minPlayers, self::MELEE_TEAM_SIZES, true)) {
            throw new TournamentRuleException(
                'invalid_melee_size',
                'Super Mêlée teams are doublette (2) or triplette (3).',
                422,
            );
        }

        return $minPlayers;
    }

    public function meleeRounds(?int $rounds): int
    {
        if ($rounds === null || $rounds < self::MELEE_ROUNDS_MIN || $rounds > self::MELEE_ROUNDS_MAX) {
            throw new TournamentRuleException(
                'invalid_melee_rounds',
                sprintf('The number of rounds must be between %d and %d.', self::MELEE_ROUNDS_MIN, self::MELEE_ROUNDS_MAX),
                422,
            );
        }

        return $rounds;
    }

    public function missingPlayers(int $playerCount, int $playersPerTeam): int
    {
        $groupSize = $playersPerTeam * 2;
        if ($playerCount > 0 && $playerCount % $groupSize === 0) {
            return 0;
        }
        if ($playerCount < $groupSize) {
            return $groupSize - $playerCount;
        }

        return $groupSize - ($playerCount % $groupSize);
    }
}
