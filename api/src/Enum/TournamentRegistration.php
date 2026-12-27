<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * How much a tournament counts: an unrecorded one stays out of the player records.
 */
enum TournamentRegistration: string
{
    case UNRECORDED = 'unrecorded';
    case UNOFFICIAL = 'unofficial';
    case OFFICIAL = 'official';
}
