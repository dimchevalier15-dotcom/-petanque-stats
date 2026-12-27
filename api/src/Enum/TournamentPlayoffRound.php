<?php

declare(strict_types=1);

namespace App\Enum;

enum TournamentPlayoffRound: string
{
    case ROUND_OF_32 = 'round_of_32';
    case ROUND_OF_16 = 'round_of_16';
    case QUARTER = 'quarter';
    case SEMI = 'semi';
    case FINAL = 'final';
    case THIRD_PLACE = 'third_place';
    /** Extra match between teams exactly tied for the last qualifying places. */
    case TIEBREAK = 'tiebreak';
}
