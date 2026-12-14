<?php

declare(strict_types=1);

namespace App\Enum;

enum SlovakDistribution: string
{
    case FIXED_SEEDING = 'fixed_seeding';
    case RANDOM = 'random';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $distribution): string => $distribution->value, self::cases());
    }
}
