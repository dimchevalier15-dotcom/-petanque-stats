<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Entity\Tournament;
use App\Enum\TournamentStatus;
use DateTimeImmutable;
use DateTimeZone;

/** Whether today falls on a tournament the player is due to play. */
final class TournamentDayWindow
{
    public function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today', new DateTimeZone('Europe/Paris'));
    }

    public function includes(Tournament $tournament, DateTimeImmutable $today): bool
    {
        if ($tournament->getStatus() === TournamentStatus::FINISHED) {
            return false;
        }
        $start = $tournament->getStartsAt();
        $end = $tournament->getEndsAt();
        if ($start === null && $end === null) {
            return $tournament->getStatus() === TournamentStatus::IN_PROGRESS;
        }
        $from = ($start ?? $end)?->format('Y-m-d');
        $to = ($end ?? $start)?->format('Y-m-d');
        $day = $today->format('Y-m-d');

        return $from !== null && $to !== null && $day >= $from && $day <= $to;
    }
}
