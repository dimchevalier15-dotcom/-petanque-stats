<?php

declare(strict_types=1);

namespace App\Tests\Service\Tournament;

use App\Service\Tournament\SuperMeleeRanking;
use PHPUnit\Framework\TestCase;

final class SuperMeleeRankingTest extends TestCase
{
    public function testOrdersByWinsThenPointAverageThenPointsScored(): void
    {
        $ranking = new SuperMeleeRanking();
        $players = [
            ['id' => 1, 'name' => 'Ada'],
            ['id' => 2, 'name' => 'Blaise'],
            ['id' => 3, 'name' => 'Coco'],
            ['id' => 4, 'name' => 'Dino'],
        ];
        $standings = $ranking->rank($players, [
            ['home' => [1, 2], 'away' => [3, 4], 'score1' => 13, 'score2' => 5],
            ['home' => [1, 3], 'away' => [2, 4], 'score1' => 13, 'score2' => 10],
        ]);

        self::assertSame([1, 2, 3, 4], array_map(static fn ($row) => $row->teamId, $standings));
        self::assertSame([1, 2, 3, 4], array_map(static fn ($row) => $row->position, $standings));
        self::assertSame(2, $standings[0]->wins);
        self::assertSame(0, $standings[0]->losses);
        self::assertSame(26, $standings[0]->pointsFor);
        self::assertSame(15, $standings[0]->pointsAgainst);
        self::assertSame(11, $standings[0]->pointsDifference);
        self::assertSame(1, $standings[1]->wins);
        self::assertSame(1, $standings[1]->losses);
        self::assertSame(5, $standings[1]->pointsDifference);
        self::assertSame(-5, $standings[2]->pointsDifference);
        self::assertSame(0, $standings[3]->wins);
        self::assertSame(2, $standings[3]->losses);
    }

    public function testPointAverageBreaksATieOnWins(): void
    {
        $ranking = new SuperMeleeRanking();
        $standings = $ranking->rank(
            [
                ['id' => 1, 'name' => 'Ada'],
                ['id' => 2, 'name' => 'Blaise'],
                ['id' => 3, 'name' => 'Coco'],
                ['id' => 4, 'name' => 'Dino'],
            ],
            [
                ['home' => [1], 'away' => [3], 'score1' => 13, 'score2' => 1],
                ['home' => [2], 'away' => [4], 'score1' => 13, 'score2' => 9],
            ],
        );

        self::assertSame(1, $standings[0]->wins);
        self::assertSame(1, $standings[1]->wins);
        self::assertSame(1, $standings[0]->teamId);
        self::assertSame(12, $standings[0]->pointsDifference);
        self::assertSame(2, $standings[1]->teamId);
        self::assertSame(4, $standings[1]->pointsDifference);
    }

    public function testPointsScoredBreakATieOnWinsAndPointAverage(): void
    {
        $ranking = new SuperMeleeRanking();
        $standings = $ranking->rank(
            [
                ['id' => 1, 'name' => 'Ada'],
                ['id' => 2, 'name' => 'Blaise'],
                ['id' => 3, 'name' => 'Coco'],
                ['id' => 4, 'name' => 'Dino'],
            ],
            [
                ['home' => [1], 'away' => [3], 'score1' => 13, 'score2' => 5],
                ['home' => [2], 'away' => [4], 'score1' => 10, 'score2' => 2],
            ],
        );

        self::assertSame([1, 2], [$standings[0]->teamId, $standings[1]->teamId]);
        self::assertSame(8, $standings[0]->pointsDifference);
        self::assertSame(8, $standings[1]->pointsDifference);
        self::assertSame(13, $standings[0]->pointsFor);
        self::assertSame(10, $standings[1]->pointsFor);
    }

    public function testExactTiesStayOnTheSamePlace(): void
    {
        $ranking = new SuperMeleeRanking();
        $standings = $ranking->rank(
            [
                ['id' => 1, 'name' => 'Ada'],
                ['id' => 2, 'name' => 'Blaise'],
                ['id' => 3, 'name' => 'Coco'],
                ['id' => 4, 'name' => 'Dino'],
            ],
            [
                ['home' => [1, 2], 'away' => [3, 4], 'score1' => 13, 'score2' => 8],
            ],
        );

        self::assertSame(1, $standings[0]->position);
        self::assertSame(1, $standings[1]->position);
        self::assertSame(3, $standings[2]->position);
        self::assertSame(3, $standings[3]->position);
        self::assertSame(13, $standings[0]->pointsFor);
        self::assertSame(8, $standings[0]->pointsAgainst);
        self::assertSame(5, $standings[0]->pointsDifference);
        self::assertFalse($standings[0]->tieUnresolved);
    }

    public function testADrawDoesNotAwardAWin(): void
    {
        $ranking = new SuperMeleeRanking();
        $standings = $ranking->rank(
            [
                ['id' => 1, 'name' => 'Ada'],
                ['id' => 2, 'name' => 'Blaise'],
            ],
            [
                ['home' => [1], 'away' => [2], 'score1' => 8, 'score2' => 8],
            ],
        );

        self::assertSame(0, $standings[0]->wins);
        self::assertSame(0, $standings[0]->pointsFor);
        self::assertSame(0, $standings[1]->wins);
    }
}
