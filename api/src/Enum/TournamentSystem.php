<?php

declare(strict_types=1);

namespace App\Enum;

enum TournamentSystem: string
{
    case ROUND_ROBIN = 'round_robin';
    case DOUBLE_ELIM_POOLS = 'double_elim_pools';
    case SWISS = 'swiss';
    case KNOCKOUT = 'knockout';
    case DOUBLE_ELIMINATION = 'double_elimination';
    case ABCD = 'abcd';
    case SUPER_MELEE = 'super_melee';
    case MELEE = 'melee';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $system): string => $system->value, self::cases());
    }

    public function usesIndividualRoster(): bool
    {
        return $this === self::MELEE || $this === self::SUPER_MELEE;
    }

    public function isRanking(): bool
    {
        return $this === self::ROUND_ROBIN || $this === self::SWISS || $this === self::DOUBLE_ELIM_POOLS;
    }

    public function isBracket(): bool
    {
        return $this === self::KNOCKOUT || $this === self::DOUBLE_ELIMINATION || $this === self::ABCD;
    }
}
