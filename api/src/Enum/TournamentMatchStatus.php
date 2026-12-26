<?php

declare(strict_types=1);

namespace App\Enum;

enum TournamentMatchStatus: string
{
    case SCHEDULED = 'scheduled';
    case IN_PROGRESS = 'in_progress';
    case FINISHED = 'finished';
}
