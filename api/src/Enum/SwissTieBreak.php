<?php

declare(strict_types=1);

namespace App\Enum;

enum SwissTieBreak: string
{
    /** Wins, then Buchholz, then fine Buchholz. */
    case BUCHHOLZ = 'buchholz';

    /** Wins, then point difference, then points scored. */
    case POINT_AVERAGE = 'point_average';
}
