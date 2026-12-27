<?php

declare(strict_types=1);

namespace App\Tests\Service\Tournament;

use App\Enum\TournamentSystem;
use App\Service\Tournament\Stage\StageSettings;
use App\Service\Tournament\TournamentRuleException;
use PHPUnit\Framework\TestCase;

final class StageSettingsTest extends TestCase
{
    public function testSwissTieBreakDefaultsToBuchholzAndRejectsUnknownValues(): void
    {
        $settings = new StageSettings();

        self::assertSame('buchholz', $settings->normalize(TournamentSystem::SWISS, ['rounds' => 3], false)['tieBreak']);
        self::assertSame('point_average', $settings->normalize(TournamentSystem::SWISS, ['rounds' => 3, 'tieBreak' => 'point_average'], false)['tieBreak']);
        $this->expectException(TournamentRuleException::class);
        $settings->normalize(TournamentSystem::SWISS, ['rounds' => 3, 'tieBreak' => 'coin_toss'], false);
    }

    public function testKnockoutKeepsTheThirdPlaceMatchFlag(): void
    {
        $settings = new StageSettings();

        self::assertSame(['thirdPlaceMatch' => false], $settings->normalize(TournamentSystem::KNOCKOUT, [], false));
        self::assertSame(['thirdPlaceMatch' => false], $settings->normalize(TournamentSystem::KNOCKOUT, ['thirdPlaceMatch' => false], false));
        self::assertSame(['thirdPlaceMatch' => true], $settings->normalize(TournamentSystem::KNOCKOUT, ['thirdPlaceMatch' => true], false));
        self::assertSame([], $settings->normalize(TournamentSystem::DOUBLE_ELIMINATION, ['thirdPlaceMatch' => true], false));
    }
}
