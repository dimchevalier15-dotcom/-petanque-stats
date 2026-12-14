<?php

declare(strict_types=1);

namespace App\Enum;

enum TournamentDayPhase: string
{
    case CHAMPIONSHIP = 'championship';
    case CATCH_UP = 'catch_up';
    case PLAYOFF = 'playoff';
    case SWISS = 'swiss';
    case KNOCKOUT = 'knockout';
    case GROUP = 'group';
    case MELEE = 'melee';
}
