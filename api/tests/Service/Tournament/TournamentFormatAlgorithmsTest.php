<?php

declare(strict_types=1);

namespace App\Tests\Service\Tournament;

use App\Service\Tournament\MastersGroupRanking;
use App\Service\Tournament\MastersGroups;
use App\Service\Tournament\FullRankingRound;
use App\Service\Tournament\KnockoutDraw;
use App\Service\Tournament\KnockoutPlaces;
use App\Service\Tournament\SwissStanding;
use App\Enum\SwissTieBreak;
use App\Service\Tournament\PairingImpossibleException;
use App\Service\Tournament\PlayoffSeeding;
use App\Service\Tournament\SwissPairing;
use App\Service\Tournament\TournamentPairKey;
use PHPUnit\Framework\TestCase;

final class TournamentFormatAlgorithmsTest extends TestCase
{
    public function testSwissRoundPairsEveryoneOnceAndGivesOneByeWhenOdd(): void
    {
        $plan = (new SwissPairing())->plan([1, 2, 3, 4, 5], [], [], [], [5, 1, 2, 3, 4]);

        self::assertSame(5, $plan->byeTeamId);
        self::assertCount(2, $plan->pairs);
        $seen = [5 => true];
        foreach ($plan->pairs as [$home, $away]) {
            self::assertNotSame($home, $away);
            self::assertArrayNotHasKey($home, $seen);
            self::assertArrayNotHasKey($away, $seen);
            $seen[$home] = true;
            $seen[$away] = true;
        }
        $covered = array_keys($seen);
        sort($covered);
        self::assertSame([1, 2, 3, 4, 5], $covered);
    }

    public function testSwissByeStaysWithTheFewestWinsAndIsNotRepeated(): void
    {
        $pairing = new SwissPairing();
        $first = $pairing->plan([1, 2, 3], [1 => 0, 2 => 2, 3 => 2], [], [], [1, 2, 3]);
        self::assertSame(1, $first->byeTeamId);

        $second = $pairing->plan(
            [1, 2, 3],
            [1 => 1, 2 => 1, 3 => 1],
            [1 => 1],
            [],
            [1, 2, 3],
        );
        self::assertNotSame(1, $second->byeTeamId);
        self::assertContains($second->byeTeamId, [2, 3]);
    }

    public function testSwissPairsSameScoreGroupsAndFloatsTheOddTeamDown(): void
    {
        $plan = (new SwissPairing())->plan(
            [1, 2, 3, 4],
            [1 => 2, 2 => 2, 3 => 2, 4 => 0],
            [],
            [],
            [1, 2, 3, 4],
        );

        $sameScore = false;
        foreach ($plan->pairs as [$home, $away]) {
            if (($home === 1 || $home === 2 || $home === 3) && ($away === 1 || $away === 2 || $away === 3)) {
                $sameScore = true;
            }
        }
        self::assertTrue($sameScore);
        self::assertNull($plan->byeTeamId);
    }

    public function testSwissRefusesARematchWhenNoOtherPairingExists(): void
    {
        $blocked = [
            TournamentPairKey::of(1, 2) => true,
            TournamentPairKey::of(1, 3) => true,
        ];
        $this->expectException(PairingImpossibleException::class);
        (new SwissPairing())->plan([1, 2, 3], [], [1 => 1], $blocked, [2, 3, 1]);
    }

    public function testSwissNeverRepeatsAPairAcrossRounds(): void
    {
        $pairing = new SwissPairing();
        $teams = [1, 2, 3, 4, 5, 6];
        $wins = array_fill_keys($teams, 0);
        $blocked = [];
        for ($round = 0; $round < 3; ++$round) {
            $plan = $pairing->plan($teams, $wins, [], $blocked, $teams);
            self::assertNull($plan->byeTeamId);
            foreach ($plan->pairs as [$home, $away]) {
                $key = TournamentPairKey::of($home, $away);
                self::assertArrayNotHasKey($key, $blocked);
                $blocked[$key] = true;
                $wins[$home < $away ? $home : $away] += 1;
            }
        }
    }

    public function testPlayoffSeedsFollowTheStandardBracket(): void
    {
        $seeding = new PlayoffSeeding();

        self::assertSame([1, 4, 2, 3], $seeding->seedOrder(4));
        self::assertSame([1, 8, 4, 5, 2, 7, 3, 6], $seeding->seedOrder(8));
        self::assertSame([[10, 40], [20, 30]], $seeding->pairs([10, 20, 30, 40]));
    }

    public function testKnockoutByesCompleteTheNextPowerOfTwo(): void
    {
        $draw = new KnockoutDraw();
        foreach ([4 => 0, 8 => 0, 16 => 0, 12 => 4] as $teams => $byes) {
            $round = $draw->opening(range(1, $teams));
            self::assertCount($byes, $round['byes']);
            self::assertCount(($teams - $byes) / 2, $round['pairs']);
        }
        $first = $draw->opening(range(1, 12));
        $advancers = $draw->advanceOpening($first['slots'], [101, 102, 103, 104, 105, 106, 107, 108]);
        self::assertCount(8, $advancers);
        self::assertSame($draw->nextPowerOfTwo(12), 16);
    }

    public function testTwoQualifiersFromTheSameGroupStayInOppositeHalves(): void
    {
        $cross = new \App\Service\Tournament\CrossGroupSeeding();
        $draw = new KnockoutDraw();
        $order = $cross->order([[11, 21], [12, 22], [13, 23], [14, 24]]);
        $pairs = $draw->opening($order)['pairs'];

        self::assertSame([[11, 23], [14, 22], [12, 24], [13, 21]], $pairs);
        self::assertSame([[11, 22], [12, 21]], $draw->opening($cross->order([[11, 21], [12, 22]]))['pairs']);
    }

    public function testOpeningKnockoutCrossesGroupSeeds(): void
    {
        $draw = new KnockoutDraw();

        self::assertSame([[1, 4], [2, 3]], $draw->opening([1, 2, 3, 4])['pairs']);
        self::assertSame([[1, 8], [4, 5], [2, 7], [3, 6]], $draw->opening([1, 2, 3, 4, 5, 6, 7, 8])['pairs']);
        $six = $draw->opening([1, 2, 3, 4, 5, 6]);
        self::assertSame([1, 2], $six['byes']);
        self::assertSame([[4, 5], [3, 6]], $six['pairs']);
        self::assertSame([1, 2], $draw->advanceOpening($draw->opening([1, 2, 3, 4])['slots'], [1, 2]));
    }

    public function testFullRankingChoosesClassicOrCadrage(): void
    {
        $round = new FullRankingRound();

        self::assertSame('classic', $round->describe(4)['kind']);
        self::assertSame('classic', $round->describe(8)['kind']);
        self::assertSame('classic', $round->describe(12)['kind']);
        self::assertSame('classic', $round->describe(20)['kind']);
        self::assertSame('classic', $round->describe(68)['kind']);
        self::assertSame(['kind' => 'cadrage', 'playing' => 4, 'exempt' => 2], $round->describe(6));
        self::assertSame(['kind' => 'cadrage', 'playing' => 4, 'exempt' => 6], $round->describe(10));
        self::assertSame(['kind' => 'cadrage', 'playing' => 4, 'exempt' => 30], $round->describe(34));
        self::assertSame('final', $round->describe(2)['kind']);
        self::assertSame(['kind' => 'cadrage', 'playing' => 2, 'exempt' => 1], $round->describe(3));
    }

    public function testKnockoutPlacesShareAnEliminationRoundAndSwissRanksByWinsFirst(): void
    {
        $places = (new KnockoutPlaces())->places([1, 2, 3, 4], [
            [['winner' => 1, 'loser' => 4], ['winner' => 2, 'loser' => 3]],
            [['winner' => 1, 'loser' => 2]],
        ]);
        ksort($places);
        self::assertSame([1 => 1, 2 => 2, 3 => 3, 4 => 3], $places);

        $standing = new SwissStanding();
        $rows = $standing->rank([1, 2, 3], [[1, 2, 13, 8]], [3]);
        self::assertSame(1, $rows[0]['teamId']);
        self::assertSame(1, $rows[0]['wins']);
        self::assertSame(3, $rows[1]['teamId']);
        self::assertSame(1, $rows[1]['wins']);
        self::assertSame(0, $rows[2]['wins']);
        // Team 1 met an opponent with a better Buchholz than the bye of team 3.
        self::assertFalse($standing->cutoffTied($rows, 1));
        self::assertFalse($standing->cutoffTied($rows, 2));
    }

    public function testSwissBuchholzSumsOpponentWinsThenOpponentBuchholz(): void
    {
        $rows = (new SwissStanding())->rank(
            [1, 2, 3, 4, 5, 6],
            [[5, 2, 13, 0], [3, 4, 13, 12], [1, 6, 13, 0], [5, 3, 13, 11], [1, 2, 13, 5], [4, 6, 13, 7]],
            [],
        );

        self::assertSame([5, 1, 3, 4, 2, 6], array_column($rows, 'teamId'));
        self::assertSame([1, 0, 3, 1, 4, 3], array_column($rows, 'buchholz'));
        self::assertSame([7, 7, 2, 6, 1, 1], array_column($rows, 'fineBuchholz'));
    }

    public function testSwissPointAverageUsesDifferenceThenPointsScored(): void
    {
        $standing = new SwissStanding();
        $matches = [[1, 2, 7, 3], [3, 4, 13, 9], [5, 6, 13, 0]];
        $rows = $standing->rank([1, 2, 3, 4, 5, 6], $matches, [], SwissTieBreak::POINT_AVERAGE);

        self::assertSame([5, 3, 1], array_column(array_slice($rows, 0, 3), 'teamId'));
        self::assertFalse($standing->cutoffTied($rows, 2, SwissTieBreak::POINT_AVERAGE));
    }

    public function testSwissBuchholzFallsBackToPointAverageThenPointsScored(): void
    {
        $standing = new SwissStanding();
        $matches = [
            [1, 2, 13, 8],
            [3, 4, 13, 8],
            [1, 3, 13, 10],
            [2, 4, 13, 10],
        ];
        $rows = $standing->rank([1, 2, 3, 4], $matches, [], SwissTieBreak::BUCHHOLZ);

        self::assertSame([1, 3, 2, 4], array_column($rows, 'teamId'));
        self::assertSame([2, 1, 1, 0], array_column($rows, 'wins'));
        self::assertSame([2, 2, 2, 2], array_column($rows, 'buchholz'));
        self::assertSame([4, 4, 4, 4], array_column($rows, 'fineBuchholz'));
        self::assertFalse($standing->cutoffTied($rows, 2, SwissTieBreak::BUCHHOLZ));
    }

    public function testSwissByeScoresThirteenSevenWithoutBuchholz(): void
    {
        $rows = (new SwissStanding())->rank([1], [], [1], SwissTieBreak::POINT_AVERAGE);

        self::assertSame([1, 13, 7, 0], [$rows[0]['wins'], $rows[0]['pointsFor'], $rows[0]['pointsAgainst'], $rows[0]['buchholz']]);
    }

    public function testSwissTieBreakRoundsEliminateUntilThePlacesAreFilled(): void
    {
        $standing = new SwissStanding();
        // Three teams with no match at all are exactly tied for two places.
        $rows = $standing->rank([1, 2, 3], [], []);
        $first = $standing->settle($rows, 2, SwissTieBreak::BUCHHOLZ, []);
        self::assertSame([1, 2, 3], $first['contenders']);
        self::assertSame(['pairs' => [[2, 3]], 'waiting' => [1]], $standing->tieBreakRound($first['contenders'], $first['places']));

        $settled = $standing->settle($rows, 2, SwissTieBreak::BUCHHOLZ, [[2]]);
        self::assertSame([], $settled['contenders']);
        self::assertSame([1, 3, 2], array_column($settled['rows'], 'teamId'));

        $one = $standing->settle($rows, 1, SwissTieBreak::BUCHHOLZ, [[3]]);
        self::assertSame([1, 2], $one['contenders']);
        self::assertSame([2, 1, 3], array_column($standing->settle($rows, 1, SwissTieBreak::BUCHHOLZ, [[3], [1]])['rows'], 'teamId'));
    }

    public function testFullRankingSimulationRanksEveryTeamWithoutARematch(): void
    {
        foreach ([4, 6, 8, 10, 12, 20, 34, 68] as $count) {
            $ranks = $this->simulateFullRanking(range(1, $count));
            $ordered = $ranks;
            sort($ordered);
            self::assertSame(range(1, $count), $ordered);
            self::assertCount($count, array_unique($ranks));
        }
    }

    /**
     * @param list<int> $teamIds
     * @return list<int> ranks by team order
     */
    private function simulateFullRanking(array $teamIds): array
    {
        $round = new FullRankingRound();
        $branches = [['ids' => $teamIds, 'from' => 1]];
        $played = [];
        $ranks = [];
        $guard = 0;
        while ($branches !== []) {
            self::assertLessThan(40, ++$guard);
            $next = [];
            foreach ($branches as $branch) {
                $ids = $branch['ids'];
                if (count($ids) === 1) {
                    $ranks[$ids[0]] = $branch['from'];
                    continue;
                }
                $shape = $round->describe(count($ids));
                $winners = [];
                for ($index = 0; $index < $shape['playing']; $index += 2) {
                    $home = $ids[$index];
                    $away = $ids[$index + 1];
                    self::assertNotSame($home, $away);
                    $key = TournamentPairKey::of($home, $away);
                    self::assertArrayNotHasKey($key, $played);
                    $played[$key] = true;
                    $winners[] = min($home, $away);
                }
                $split = $round->split($ids, $winners, $branch['from']);
                self::assertCount($shape['exempt'], $split['exempts']);
                self::assertSame($branch['from'] + count($split['upper']), $split['lowerFrom']);
                if ($split['upper'] !== []) {
                    $next[] = ['ids' => $split['upper'], 'from' => $split['upperFrom']];
                }
                if ($split['lower'] !== []) {
                    $next[] = ['ids' => $split['lower'], 'from' => $split['lowerFrom']];
                }
            }
            $branches = $next;
        }
        ksort($ranks);

        return array_values($ranks);
    }

    public function testMastersGroupProducesOneSeedAndOneBarragiste(): void
    {
        $masters = new MastersGroups();
        self::assertFalse($masters->acceptsTeamCount(6));
        self::assertTrue($masters->acceptsTeamCount(8));

        $opening = $masters->openingPairs([1, 2, 3, 4, 5, 6, 7, 8]);
        self::assertSame([[1, 2], [3, 4], [5, 6], [7, 8]], $opening);

        $cross = $masters->crossPairs([
            ['winner' => 1, 'loser' => 2],
            ['winner' => 3, 'loser' => 4],
            ['winner' => 5, 'loser' => 6],
            ['winner' => 7, 'loser' => 8],
        ]);
        self::assertSame([[1, 3], [2, 4], [5, 7], [6, 8]], $cross);

        $barrage = $masters->barragePairs([
            ['winner' => 1, 'loser' => 3],
            ['winner' => 2, 'loser' => 4],
            ['winner' => 5, 'loser' => 7],
            ['winner' => 6, 'loser' => 8],
        ]);
        self::assertSame([[3, 2], [7, 6]], $barrage);

        $qualified = $masters->qualifiers(
            [
                ['winner' => 1, 'loser' => 3],
                ['winner' => 2, 'loser' => 4],
                ['winner' => 5, 'loser' => 7],
                ['winner' => 6, 'loser' => 8],
            ],
            [
                ['winner' => 2, 'loser' => 3],
                ['winner' => 6, 'loser' => 7],
            ],
        );
        self::assertSame([1, 5], $qualified['seeds']);
        self::assertSame([2, 6], $qualified['barragistes']);
        self::assertSame([[1, 2], [5, 6]], $masters->firstKnockoutPairs($qualified['seeds'], $qualified['barragistes']));
    }

    public function testMastersGroupRankingPutsTheSeedFirstAndTheBarrageWinnerSecond(): void
    {
        $rows = (new MastersGroupRanking())->rank([1, 2, 3, 4], [
            ['team1' => 1, 'team2' => 2, 'score1' => 13, 'score2' => 8, 'role' => 'opening'],
            ['team1' => 3, 'team2' => 4, 'score1' => 13, 'score2' => 5, 'role' => 'opening'],
            ['team1' => 1, 'team2' => 3, 'score1' => 13, 'score2' => 10, 'role' => 'winners'],
            ['team1' => 2, 'team2' => 4, 'score1' => 13, 'score2' => 9, 'role' => 'losers'],
            ['team1' => 3, 'team2' => 2, 'score1' => 13, 'score2' => 11, 'role' => 'barrage'],
        ]);

        self::assertSame([1, 3, 2, 4], array_column($rows, 'teamId'));
        self::assertSame([1, 2, 3, 4], array_column($rows, 'position'));
        self::assertTrue($rows[0]['qualified']);
        self::assertTrue($rows[1]['qualified']);
        self::assertFalse($rows[2]['qualified']);
        self::assertFalse($rows[3]['qualified']);
        self::assertSame(2, $rows[0]['wins']);
        self::assertSame(2, $rows[1]['wins']);
    }
}
