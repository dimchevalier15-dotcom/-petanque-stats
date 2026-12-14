<?php

declare(strict_types=1);

namespace App\Enum;

enum TournamentFormat: string
{
    case CHAMPIONSHIP_SINGLE_PLAYOFFS_8 = 'championship_single_playoffs_8';
    case SWISS_PLAYOFFS = 'swiss_playoffs';
    case KNOCKOUT = 'knockout';
    case KNOCKOUT_FULL_RANKING = 'knockout_full_ranking';
    case IBA_SWISS = 'iba_swiss';
    case MASTERS = 'masters';
    case SLOVAK_MASTERS = 'slovak_masters';
    case SUPER_MELEE = 'super_melee';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $format): string => $format->value, self::cases());
    }

    public function usesSwissRounds(): bool
    {
        return $this === self::SWISS_PLAYOFFS || $this === self::IBA_SWISS;
    }

    public function choosesPlayoffQualifiers(): bool
    {
        return $this === self::SWISS_PLAYOFFS;
    }
}
