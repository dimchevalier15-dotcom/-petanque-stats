<?php

declare(strict_types=1);

namespace App\Tests\Service\Tournament;

use App\Service\Tournament\Record\StageStanding;
use App\Service\Tournament\Record\TournamentOutcomeCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TournamentOutcomeCalculatorTest extends TestCase
{
    public function testWinningTheSwissThenLosingAQuarterFinalIsAQuarterFinal(): void
    {
        $swiss = $this->standing(range(1, 20), false);
        $knockout = new StageStanding(range(1, 8), [2 => 1, 3 => 2, 4 => 3, 5 => 3, 1 => 5, 6 => 5, 7 => 5, 8 => 5], true);

        $result = (new TournamentOutcomeCalculator())->result([$swiss, $knockout], 1);

        self::assertSame('quarter', $result?->level);
        self::assertSame(5, $result->place);
    }

    public function testFieldSizeUsesTheLastStageNotTheWholeEntryList(): void
    {
        $swiss = $this->standing(range(1, 20), false);
        $knockout = new StageStanding(range(1, 8), [1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 5, 6 => 5, 7 => 5, 8 => 5], true);
        $calculator = new TournamentOutcomeCalculator();

        self::assertSame(8, $calculator->fieldSize([$swiss, $knockout], 1));
        self::assertSame(20, $calculator->fieldSize([$swiss, $knockout], 15));
    }

    public function testTeamsLeftOutOfTheFinalStageArePlacedBehindItAndNeverReachALevel(): void
    {
        $swiss = $this->standing(range(1, 20), false);
        $knockout = new StageStanding(range(1, 8), [], true);
        $calculator = new TournamentOutcomeCalculator();

        $first = $calculator->result([$swiss, $knockout], 9);
        $second = $calculator->result([$swiss, $knockout], 10);

        self::assertSame(['ranked', 9], [$first?->level, $first?->place]);
        self::assertSame(['ranked', 10], [$second?->level, $second?->place]);
    }

    public function testTeamsAtTheSameRankOfTheirPoolShareThePlace(): void
    {
        $pools = new StageStanding(range(1, 8), [1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 1, 6 => 2, 7 => 3, 8 => 4], false, true);
        $knockout = new StageStanding([1, 2, 5, 6], [], true);
        $calculator = new TournamentOutcomeCalculator();

        self::assertSame(5, $calculator->result([$pools, $knockout], 3)?->place);
        self::assertSame(5, $calculator->result([$pools, $knockout], 7)?->place);
        self::assertSame(7, $calculator->result([$pools, $knockout], 4)?->place);
    }

    #[DataProvider('eliminationPlaces')]
    public function testEliminationPlaceGivesTheLevel(int $place, string $level): void
    {
        $stage = new StageStanding([1], [1 => $place], true);

        self::assertSame($level, (new TournamentOutcomeCalculator())->result([$stage], 1)?->level);
    }

    /**
     * @return iterable<array{int, string}>
     */
    public static function eliminationPlaces(): iterable
    {
        yield [1, 'winner'];
        yield [2, 'runner_up'];
        yield [3, 'third'];
        yield [4, 'ranked'];
        yield [5, 'quarter'];
        yield [8, 'quarter'];
        yield [9, 'round_of_16'];
        yield [16, 'round_of_16'];
        yield [17, 'ranked'];
    }

    public function testARankingWithoutEliminationHasNoFinalRound(): void
    {
        $result = (new TournamentOutcomeCalculator())->result([$this->standing(range(1, 12), false)], 6);

        self::assertSame(['ranked', 6], [$result?->level, $result?->place]);
    }

    public function testSeveralFinalPoolsGiveNoOverallPlace(): void
    {
        $pools = new StageStanding([1, 2, 3, 4], [1 => 1, 2 => 2, 3 => 1, 4 => 2], false, true, [1 => 2, 2 => 2, 3 => 2, 4 => 2]);

        $result = (new TournamentOutcomeCalculator())->result([$pools], 2);

        self::assertSame(['pool', null, 2], [$result?->level, $result?->place, $result?->poolPlace]);
        self::assertSame(2, (new TournamentOutcomeCalculator())->fieldSize([$pools], 2));
    }

    public function testATeamThatNeverPlayedHasNoResult(): void
    {
        self::assertNull((new TournamentOutcomeCalculator())->result([$this->standing([1, 2], false)], 3));
    }

    /**
     * @param list<int> $teamIds ranked in this order
     */
    private function standing(array $teamIds, bool $elimination): StageStanding
    {
        $ranks = [];
        foreach ($teamIds as $index => $teamId) {
            $ranks[$teamId] = $index + 1;
        }

        return new StageStanding($teamIds, $ranks, $elimination);
    }
}
