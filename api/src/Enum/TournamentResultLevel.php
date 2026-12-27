<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * How far a team went in a whole tournament.
 */
enum TournamentResultLevel: string
{
    case WINNER = 'winner';
    case RUNNER_UP = 'runner_up';
    case THIRD = 'third';
    case QUARTER = 'quarter';
    case ROUND_OF_16 = 'round_of_16';
    case RANKED = 'ranked';
    case POOL = 'pool';
}
