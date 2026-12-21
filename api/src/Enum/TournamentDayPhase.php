<?php

declare(strict_types=1);

namespace App\Enum;

enum TournamentDayPhase: string
{
    case ROUND_ROBIN = 'round_robin';
    case DOUBLE_ELIM_POOLS = 'double_elim_pools';
    case SWISS = 'swiss';
    case KNOCKOUT = 'knockout';
    case DOUBLE_ELIMINATION = 'double_elimination';
    case ABCD = 'abcd';
    case SUPER_MELEE = 'super_melee';
    case MELEE = 'melee';

    public static function fromSystem(TournamentSystem $system): self
    {
        return self::from($system->value);
    }
}
