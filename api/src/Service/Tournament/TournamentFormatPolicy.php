<?php

declare(strict_types=1);

namespace App\Service\Tournament;

final class TournamentFormatPolicy
{
    public const SWISS_ROUNDS_MIN = 1;

    public const SWISS_ROUNDS_MAX = 20;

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

    public function meleeTeamSize(int $minPlayers, int $maxPlayers): int
    {
        if ($minPlayers !== $maxPlayers || !in_array($minPlayers, self::MELEE_TEAM_SIZES, true)) {
            throw new TournamentRuleException(
                'invalid_melee_size',
                'Mêlée teams are doublette (2) or triplette (3).',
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
        return (new SuperMeleeTable())->plan($playerCount, $playersPerTeam)['missing'];
    }
}
