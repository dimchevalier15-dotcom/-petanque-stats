<?php

declare(strict_types=1);

namespace App\Tests\Service\Tournament;

use App\Enum\TournamentFormat;
use App\Service\Tournament\TournamentFormatPolicy;
use App\Service\Tournament\TournamentRuleException;
use PHPUnit\Framework\TestCase;

final class TournamentFormatPolicyTest extends TestCase
{
    private TournamentFormatPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new TournamentFormatPolicy();
    }

    public function testChampionshipKeepsEightQualifiersAndNoSwissRounds(): void
    {
        $format = TournamentFormat::CHAMPIONSHIP_SINGLE_PLAYOFFS_8;

        self::assertNull($this->policy->swissRounds($format, 5));
        self::assertSame(8, $this->policy->playoffQualifiers($format, 4));
    }

    public function testSwissPlayoffsAcceptOnlyBracketSizes(): void
    {
        $format = TournamentFormat::SWISS_PLAYOFFS;

        self::assertSame(5, $this->policy->swissRounds($format, 5));
        self::assertSame(16, $this->policy->playoffQualifiers($format, 16));

        $this->expectException(TournamentRuleException::class);
        $this->expectExceptionMessage('2, 4, 8, 16 or 32');
        try {
            $this->policy->playoffQualifiers($format, 6);
        } catch (TournamentRuleException $exception) {
            self::assertSame('invalid_playoff_qualifiers', $exception->errorCode);
            throw $exception;
        }
    }

    public function testSwissRoundsMustStayInRange(): void
    {
        $this->expectException(TournamentRuleException::class);
        try {
            $this->policy->swissRounds(TournamentFormat::IBA_SWISS, 0);
        } catch (TournamentRuleException $exception) {
            self::assertSame('invalid_swiss_rounds', $exception->errorCode);
            throw $exception;
        }
    }

    public function testIbaSwissHasNoPlayoffsAndKnockoutKeepsNoExtraCounts(): void
    {
        self::assertSame(3, $this->policy->swissRounds(TournamentFormat::IBA_SWISS, 3));
        self::assertNull($this->policy->playoffQualifiers(TournamentFormat::IBA_SWISS, 8));
        self::assertNull($this->policy->swissRounds(TournamentFormat::KNOCKOUT, 4));
        self::assertNull($this->policy->playoffQualifiers(TournamentFormat::KNOCKOUT_FULL_RANKING, 8));
    }

    public function testSuperMeleeAcceptsDoubletteTripletteAndARoundCount(): void
    {
        self::assertSame(2, $this->policy->meleeTeamSize(2, 2));
        self::assertSame(3, $this->policy->meleeTeamSize(3, 3));
        self::assertSame(7, $this->policy->meleeRounds(7));
        self::assertSame(0, $this->policy->missingPlayers(8, 2));
        self::assertSame(0, $this->policy->missingPlayers(5, 2));
        self::assertSame(0, $this->policy->missingPlayers(3, 2));
        self::assertSame(1, $this->policy->missingPlayers(1, 3));
        self::assertSame(2, $this->policy->missingPlayers(0, 3));
    }

    public function testSuperMeleeRejectsAnIncoherentTeamSize(): void
    {
        $this->expectException(TournamentRuleException::class);
        $this->policy->meleeTeamSize(2, 3);
    }

    public function testSuperMeleeRejectsARoundCountOutsideTheBounds(): void
    {
        $this->expectException(TournamentRuleException::class);
        $this->policy->meleeRounds(0);
    }

    public function testDrawsCannotBeEnabled(): void
    {
        $this->policy->assertDrawsDisabled(false);
        $this->policy->assertNoDrawPoints(0);

        $this->expectException(TournamentRuleException::class);
        try {
            $this->policy->assertDrawsDisabled(true);
        } catch (TournamentRuleException $exception) {
            self::assertSame('draws_not_allowed', $exception->errorCode);
            throw $exception;
        }
    }
}
