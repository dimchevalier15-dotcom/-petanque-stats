<?php

declare(strict_types=1);

namespace App\Tests\Service\Tournament;

use App\Service\Tournament\SuperMeleeDraw;
use App\Service\Tournament\SuperMeleeTable;
use PHPUnit\Framework\TestCase;

final class SuperMeleeDrawTest extends TestCase
{
    private SuperMeleeDraw $draw;

    protected function setUp(): void
    {
        $this->draw = new SuperMeleeDraw();
    }

    public function testDoubletteMatchHasTwoTeamsOfTwo(): void
    {
        $matches = $this->draw->arrange([1, 2, 3, 4], 2, [], []);

        self::assertCount(1, $matches);
        $this->assertRound([1, 2, 3, 4], $matches, 2);
    }

    public function testTripletteMatchHasTwoTeamsOfThree(): void
    {
        $matches = $this->draw->arrange([1, 2, 3, 4, 5, 6], 3, [], []);

        self::assertCount(1, $matches);
        $this->assertRound([1, 2, 3, 4, 5, 6], $matches, 3);
    }

    public function testEveryPlayerAppearsOnceAcrossSeveralMatches(): void
    {
        $players = range(1, 12);
        $matches = $this->draw->arrange($players, 2, [], []);

        self::assertCount(3, $matches);
        $this->assertRound($players, $matches, 2);
    }

    public function testKnownPartnersAreNotPairedAgainWhenAnotherSplitExists(): void
    {
        $matches = $this->draw->arrange([1, 2, 3, 4], 2, ['1-4' => 1], []);
        $home = $matches[0]['home'];
        $away = $matches[0]['away'];

        self::assertFalse($this->sameTeam($home, $away, 1, 4));
        $this->assertRound([1, 2, 3, 4], $matches, 2);
    }

    public function testALaterRoundAvoidsPartnersFromTheFirst(): void
    {
        $players = range(1, 8);
        $first = $this->draw->arrange($players, 2, [], []);
        $partners = [];
        foreach ($first as $match) {
            $this->remember($partners, $match['home']);
            $this->remember($partners, $match['away']);
        }
        $second = $this->draw->arrange($players, 2, $partners, []);

        self::assertSame(0, $this->repeats($second, $partners, true));
        $this->assertRound($players, $second, 2);
    }

    public function testGenerationStillReturnsADrawWhenEveryRepeatIsUnavoidable(): void
    {
        $history = [];
        foreach ([1, 2, 3, 4] as $left) {
            foreach ([1, 2, 3, 4] as $right) {
                if ($left < $right) {
                    $history[$left.'-'.$right] = 3;
                }
            }
        }
        $matches = $this->draw->arrange([1, 2, 3, 4], 2, $history, $history);

        $this->assertRound([1, 2, 3, 4], $matches, 2);
        self::assertGreaterThan(0, $this->repeats($matches, $history, true));
    }

    public function testFiveDoublettePlayersMakeOneUnevenMatch(): void
    {
        $matches = $this->draw->arrange([1, 2, 3, 4, 5], 2, [], []);

        self::assertCount(1, $matches);
        $this->assertSides($matches[0], [2, 3]);
        $this->assertPlayers([1, 2, 3, 4, 5], $matches, []);
    }

    public function testSixPlayersPlayATripletteRatherThanASinglesMatch(): void
    {
        foreach ([2, 3] as $teamSize) {
            $matches = $this->draw->arrange(range(1, 6), $teamSize, [], []);

            self::assertCount(1, $matches);
            $this->assertSides($matches[0], [3, 3]);
            $this->assertPlayers(range(1, 6), $matches, []);
        }
    }

    public function testSevenPlayersPlayThreeAgainstTwoAndOneAgainstOne(): void
    {
        foreach ([2, 3] as $teamSize) {
            $matches = $this->draw->arrange(range(1, 7), $teamSize, [], []);
            $sizes = $this->matchSizes($matches);
            sort($sizes);

            self::assertSame([2, 5], $sizes);
            $this->assertPlayers(range(1, 7), $matches, []);
            $sides = [];
            foreach ($matches as $match) {
                $sideSizes = [count($match['home']), count($match['away'])];
                sort($sideSizes);
                $sides[] = $sideSizes;
            }
            self::assertContains([1, 1], $sides);
            self::assertContains([2, 3], $sides);
        }
    }

    public function testTenPlayersPlayATripletteAndADoublette(): void
    {
        foreach ([2, 3] as $teamSize) {
            $matches = $this->draw->arrange(range(1, 10), $teamSize, [], []);
            $sizes = $this->matchSizes($matches);
            sort($sizes);

            self::assertSame([4, 6], $sizes);
            $this->assertPlayers(range(1, 10), $matches, []);
        }
    }

    public function testFourTriplettePlayersPlayADoublette(): void
    {
        $matches = $this->draw->arrange([1, 2, 3, 4], 3, [], []);

        self::assertCount(1, $matches);
        $this->assertSides($matches[0], [2, 2]);
    }

    public function testEightPlayersPlayTwoDoublettes(): void
    {
        foreach ([2, 3] as $teamSize) {
            $matches = $this->draw->arrange(range(1, 8), $teamSize, [], []);
            $sizes = $this->matchSizes($matches);
            sort($sizes);

            self::assertSame([4, 4], $sizes);
            $this->assertPlayers(range(1, 8), $matches, []);
        }
    }

    public function testFewerThanFourPlayersCannotBeDrawn(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->draw->arrange([1, 2, 3], 2, [], []);
    }

    public function testTableAvoidsSinglesThenKeepsTheChosenFormat(): void
    {
        $table = new SuperMeleeTable();

        self::assertSame([5], $table->plan(5, 2)['groups']);
        self::assertSame([6], $table->plan(6, 2)['groups']);
        self::assertSame([5, 2], $table->plan(7, 2)['groups']);
        self::assertSame([5, 2], $table->plan(7, 3)['groups']);
        self::assertSame([4, 4], $table->plan(8, 2)['groups']);
        self::assertSame([4, 4], $table->plan(8, 3)['groups']);
        self::assertSame([4, 5], $table->plan(9, 2)['groups']);
        self::assertSame([4, 5], $table->plan(9, 3)['groups']);
        self::assertSame([4, 6], $table->plan(10, 2)['groups']);
        self::assertSame([6, 4], $table->plan(10, 3)['groups']);
        self::assertSame([6, 5], $table->plan(11, 2)['groups']);
        self::assertSame([6, 5], $table->plan(11, 3)['groups']);
        self::assertSame([4, 4, 4], $table->plan(12, 2)['groups']);
        self::assertSame([6, 6], $table->plan(12, 3)['groups']);
        self::assertSame([4, 4, 5], $table->plan(13, 2)['groups']);
        self::assertSame([4, 4, 5], $table->plan(13, 3)['groups']);
        self::assertSame([4, 4, 6], $table->plan(14, 2)['groups']);
        self::assertSame([6, 4, 4], $table->plan(14, 3)['groups']);
        self::assertSame([4, 6, 5], $table->plan(15, 2)['groups']);
        self::assertSame([6, 4, 5], $table->plan(15, 3)['groups']);
        self::assertSame([4, 4, 4, 4], $table->plan(16, 2)['groups']);
        self::assertSame([6, 6, 4], $table->plan(16, 3)['groups']);
        self::assertSame([4, 4, 4, 5], $table->plan(17, 2)['groups']);
        self::assertSame([6, 6, 5], $table->plan(17, 3)['groups']);
        self::assertSame([], $table->plan(3, 3)['groups']);
        self::assertSame(0, $table->plan(7, 2)['byes']);
        self::assertSame(3, $table->plan(1, 2)['missing']);
        self::assertSame(1, $table->plan(3, 2)['missing']);
    }

    public function testMeleeTeamsKeepEveryoneAndPreferTheChosenSize(): void
    {
        $table = new SuperMeleeTable();

        self::assertSame([2, 2], $table->teams(4, 2));
        self::assertSame([2, 2], $table->teams(4, 3));
        self::assertSame([2, 3], $table->teams(5, 2));
        self::assertSame([3, 2], $table->teams(5, 3));
        self::assertSame([2, 2, 2], $table->teams(6, 2));
        self::assertSame([3, 3], $table->teams(6, 3));
        self::assertSame([2, 2, 3], $table->teams(7, 2));
        self::assertSame([3, 2, 2], $table->teams(7, 3));
        self::assertSame([2, 2, 2, 2], $table->teams(8, 2));
        self::assertSame([3, 3, 2], $table->teams(8, 3));
        self::assertSame([2, 2, 2, 2, 2], $table->teams(10, 2));
        self::assertSame([3, 3, 2, 2], $table->teams(10, 3));
        self::assertSame([], $table->teams(3, 2));
    }

    /**
     * @param list<int> $players
     * @param list<array{home: list<int>, away: list<int>}> $matches
     */
    private function assertRound(array $players, array $matches, int $teamSize): void
    {
        $seen = [];
        foreach ($matches as $match) {
            self::assertCount($teamSize, $match['home']);
            self::assertCount($teamSize, $match['away']);
            self::assertSame([], array_intersect($match['home'], $match['away']));
            foreach ([...$match['home'], ...$match['away']] as $playerId) {
                self::assertArrayNotHasKey($playerId, $seen);
                $seen[$playerId] = true;
            }
        }
        $drawn = array_keys($seen);
        sort($drawn);
        $expected = $players;
        sort($expected);
        self::assertSame($expected, $drawn);
    }

    /**
     * @param array{home: list<int>, away: list<int>} $match
     * @param list<int> $sizes
     */
    private function assertSides(array $match, array $sizes): void
    {
        $actual = [count($match['home']), count($match['away'])];
        sort($actual);
        $expected = $sizes;
        sort($expected);
        self::assertSame($expected, $actual);
        self::assertSame([], array_intersect($match['home'], $match['away']));
    }

    /**
     * @param list<int> $players
     * @param list<array{home: list<int>, away: list<int>}> $matches
     * @param list<int> $byes
     */
    private function assertPlayers(array $players, array $matches, array $byes): void
    {
        $seen = $byes;
        foreach ($matches as $match) {
            foreach ([...$match['home'], ...$match['away']] as $playerId) {
                self::assertNotContains($playerId, $seen);
                $seen[] = $playerId;
            }
        }
        sort($seen);
        $expected = $players;
        sort($expected);
        self::assertSame($expected, $seen);
    }

    /**
     * @param list<array{home: list<int>, away: list<int>}> $matches
     * @return list<int>
     */
    private function matchSizes(array $matches): array
    {
        $sizes = [];
        foreach ($matches as $match) {
            $sizes[] = count($match['home']) + count($match['away']);
        }

        return $sizes;
    }

    /**
     * @param list<int> $home
     * @param list<int> $away
     */
    private function sameTeam(array $home, array $away, int $left, int $right): bool
    {
        return (in_array($left, $home, true) && in_array($right, $home, true))
            || (in_array($left, $away, true) && in_array($right, $away, true));
    }

    /**
     * @param array<string, int> $counts
     * @param list<int> $players
     */
    private function remember(array &$counts, array $players): void
    {
        $count = count($players);
        for ($left = 0; $left < $count; ++$left) {
            for ($right = $left + 1; $right < $count; ++$right) {
                $low = min($players[$left], $players[$right]);
                $high = max($players[$left], $players[$right]);
                $counts[$low.'-'.$high] = 1;
            }
        }
    }

    /**
     * @param list<array{home: list<int>, away: list<int>}> $matches
     * @param array<string, int> $history
     */
    private function repeats(array $matches, array $history, bool $partners): int
    {
        $repeats = 0;
        foreach ($matches as $match) {
            $pairs = $partners ? [$match['home'], $match['away']] : [];
            if (!$partners) {
                continue;
            }
            foreach ($pairs as $team) {
                $count = count($team);
                for ($left = 0; $left < $count; ++$left) {
                    for ($right = $left + 1; $right < $count; ++$right) {
                        $low = min($team[$left], $team[$right]);
                        $high = max($team[$left], $team[$right]);
                        if (isset($history[$low.'-'.$high])) {
                            ++$repeats;
                        }
                    }
                }
            }
        }

        return $repeats;
    }
}
