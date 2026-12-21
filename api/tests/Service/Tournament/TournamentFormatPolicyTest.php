<?php

declare(strict_types=1);

namespace App\Tests\Service\Tournament;

use App\Service\Tournament\TournamentFormatPolicy;
use App\Service\Tournament\TournamentRuleException;
use PHPUnit\Framework\TestCase;

final class TournamentFormatPolicyTest extends TestCase
{
    public function testDrawsStayDisabled(): void
    {
        $policy = new TournamentFormatPolicy();
        $this->expectException(TournamentRuleException::class);
        $policy->assertDrawsDisabled(true);
    }

    public function testMeleeRoundsStayInRange(): void
    {
        $policy = new TournamentFormatPolicy();
        self::assertSame(5, $policy->meleeRounds(5));
    }
}
