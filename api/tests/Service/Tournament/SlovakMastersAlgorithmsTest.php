<?php

declare(strict_types=1);

namespace App\Tests\Service\Tournament;

use App\Service\Tournament\SlovakMastersBracket;
use App\Service\Tournament\SlovakMastersDistribution;
use App\Service\Tournament\SlovakMastersRanking;
use App\Service\Tournament\SlovakMastersRoundRobin;
use App\Service\Tournament\SlovakMastersSettings;
use App\Service\Tournament\TournamentRuleException;
use PHPUnit\Framework\TestCase;

final class SlovakMastersAlgorithmsTest extends TestCase
{
    public function testSettingsAcceptTheTwoPublishedDrawsAndRejectAnUnevenKnockout(): void
    {
        $women = SlovakMastersSettings::parse(1, 8, 4, 'fixed_seeding');
        self::assertSame(4, $women->qualifiedCount());
        $men = SlovakMastersSettings::parse(2, 8, 2, 'random');
        self::assertSame(4, $men->qualifiedCount());

        $this->expectException(TournamentRuleException::class);
        SlovakMastersSettings::parse(2, 8, 3, 'fixed_seeding');
    }

    public function testFixedSeedingFillsTwoGroupsOfEightInThePublishedOrder(): void
    {
        $groups = (new SlovakMastersDistribution())->snake(range(1, 16), 2);

        self::assertSame([1, 4, 5, 8, 9, 12, 13, 16], $groups[1]);
        self::assertSame([2, 3, 6, 7, 10, 11, 14, 15], $groups[2]);
    }

    public function testLowerSeedStaysAheadAndUnseededTeamsAreDrawnLast(): void
    {
        $distribution = new SlovakMastersDistribution();
        $entries = [
            ['id' => 30, 'seeding' => 2, 'registeredAt' => 20],
            ['id' => 10, 'seeding' => 2, 'registeredAt' => 10],
            ['id' => 20, 'seeding' => 1, 'registeredAt' => 30],
            ['id' => 11, 'seeding' => 0, 'registeredAt' => 10],
            ['id' => 12, 'seeding' => 0, 'registeredAt' => 40],
            ['id' => 13, 'seeding' => 9, 'registeredAt' => 50],
        ];
        $orders = [];
        for ($attempt = 0; $attempt < 40; ++$attempt) {
            $ids = $distribution->rankIds($entries);
            self::assertSame(20, $ids[0]);
            self::assertEqualsCanonicalizing([30, 10], array_slice($ids, 1, 2));
            self::assertSame(13, $ids[3]);
            self::assertEqualsCanonicalizing([11, 12], array_slice($ids, 4));
            $orders[implode(',', $ids)] = true;
        }

        self::assertGreaterThan(1, count($orders));
    }

    public function testRandomDealKeepsEveryGroupTheSameSize(): void
    {
        $groups = (new SlovakMastersDistribution())->deal(range(1, 16), 2);

        self::assertCount(8, $groups[1]);
        self::assertCount(8, $groups[2]);
        self::assertSame([], array_intersect($groups[1], $groups[2]));
    }

    public function testLaneDrawShufflesEachWaveWithoutRepeatingACourt(): void
    {
        $distribution = new SlovakMastersDistribution();
        $leftTheCatalogOrder = false;
        for ($try = 0; $try < 40; ++$try) {
            $lanes = $distribution->lanesForMatches([1, 2, 3, 4], 6);
            self::assertCount(6, $lanes);
            $firstWave = array_slice($lanes, 0, 4);
            sort($firstWave);
            self::assertSame([1, 2, 3, 4], $firstWave);
            self::assertCount(2, array_unique(array_slice($lanes, 4, 2)));
            if ($lanes !== [1, 2, 3, 4, 1, 2]) {
                $leftTheCatalogOrder = true;
            }
        }
        self::assertTrue($leftTheCatalogOrder);
    }

    public function testGroupOfEightIsASingleRoundRobin(): void
    {
        $rounds = (new SlovakMastersRoundRobin())->rounds(range(1, 8));

        self::assertCount(7, $rounds);
        $pairs = [];
        foreach ($rounds as $round) {
            self::assertCount(4, $round['pairs']);
            self::assertSame([], $round['byes']);
            $playing = [];
            foreach ($round['pairs'] as [$home, $away]) {
                $playing[] = $home;
                $playing[] = $away;
                $pairs[] = min($home, $away).'-'.max($home, $away);
            }
            sort($playing);
            self::assertSame(range(1, 8), $playing);
        }
        self::assertCount(28, array_unique($pairs));
    }

    public function testRankingAppliesEachCriterionInOrderAndKeepsTheDraw(): void
    {
        $ranking = new SlovakMastersRanking();

        $byWins = $ranking->rank([1, 2], [[1, 2, 13, 5]], [1 => 1, 2 => 2]);
        self::assertSame(1, $byWins[0]['teamId']);

        $byHeadToHead = $ranking->rank(
            [1, 2, 3, 4],
            [
                [1, 2, 13, 12],
                [1, 4, 13, 12],
                [2, 3, 13, 0],
                [2, 4, 13, 0],
                [3, 1, 13, 0],
                [4, 3, 13, 0],
            ],
            [1 => 4, 2 => 1, 3 => 2, 4 => 3],
        );
        self::assertSame([1, 2], array_slice(array_column($byHeadToHead, 'teamId'), 0, 2));

        $byHeadToHeadDifference = $ranking->rank(
            [1, 2, 3],
            [[1, 2, 13, 5], [2, 3, 13, 12], [3, 1, 13, 1]],
            [1 => 1, 2 => 2, 3 => 3],
        );
        self::assertSame(3, $byHeadToHeadDifference[0]['teamId']);

        $byHeadToHeadPoints = $ranking->rank(
            [1, 2, 3],
            [[1, 2, 13, 7], [2, 3, 13, 7], [3, 1, 10, 4]],
            [1 => 9, 2 => 8, 3 => 7],
        );
        self::assertSame(2, $byHeadToHeadPoints[0]['teamId']);

        $byOverallDifference = $ranking->rank(
            [1, 2, 3, 4],
            [
                [1, 2, 13, 12],
                [2, 3, 13, 12],
                [3, 1, 13, 12],
                [1, 4, 13, 0],
                [2, 4, 13, 5],
                [3, 4, 13, 10],
            ],
            [1 => 3, 2 => 2, 3 => 1, 4 => 4],
        );
        self::assertSame([1, 2, 3, 4], array_column($byOverallDifference, 'teamId'));

        $byOverallPoints = $ranking->rank(
            [1, 2, 3, 4],
            [
                [1, 2, 10, 8],
                [2, 3, 10, 8],
                [3, 1, 10, 8],
                [1, 4, 13, 1],
                [2, 4, 12, 0],
                [3, 4, 11, 0],
            ],
            [1 => 3, 2 => 1, 3 => 2, 4 => 4],
        );
        self::assertSame([1, 2], array_slice(array_column($byOverallPoints, 'teamId'), 0, 2));

        $drawn = $ranking->rank([1, 2], [], [1 => 2, 2 => 1]);
        self::assertSame([2, 1], array_column($drawn, 'teamId'));
        $again = $ranking->rank([1, 2], [], [1 => 2, 2 => 1]);
        self::assertSame(array_column($drawn, 'teamId'), array_column($again, 'teamId'));
    }

    public function testKnockoutPairsFollowTheSingleGroupAndTwoGroupExamples(): void
    {
        $bracket = new SlovakMastersBracket();

        self::assertSame([[1, 4], [2, 3]], $bracket->firstRoundPairs([[1, 2, 3, 4]]));
        self::assertSame(
            [[11, 22], [21, 12]],
            $bracket->firstRoundPairs([[11, 12], [21, 22]]),
        );
    }

    public function testFourGroupsDoNotPlaceTheSameGroupInOneHalf(): void
    {
        $seeds = (new SlovakMastersBracket())->seedList([
            [1, 11],
            [2, 12],
            [3, 13],
            [4, 14],
        ]);
        $halfA = [$seeds[0], $seeds[7], $seeds[3], $seeds[4]];
        $groups = [
            1 => 1, 11 => 1,
            2 => 2, 12 => 2,
            3 => 3, 13 => 3,
            4 => 4, 14 => 4,
        ];
        $seen = [];
        foreach ($halfA as $teamId) {
            self::assertArrayNotHasKey($groups[$teamId], $seen);
            $seen[$groups[$teamId]] = true;
        }
    }
}
