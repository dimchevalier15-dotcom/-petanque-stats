<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Entity\Player;
use App\Entity\Tournament;
use App\Entity\TournamentMatch;
use App\Entity\TournamentMeleeAssignment;
use App\Entity\TournamentStage;
use App\Enum\TournamentDayPhase;
use App\Enum\TournamentMatchPhase;
use App\Repository\TournamentDayRepository;
use App\Repository\TournamentMatchRepository;
use App\Repository\TournamentMeleeAssignmentRepository;
use App\Repository\TournamentMeleeEntryRepository;
use Doctrine\ORM\EntityManagerInterface;

final class SuperMeleeSchedule
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TournamentDayRepository $days,
        private TournamentMatchRepository $matches,
        private TournamentMeleeEntryRepository $entries,
        private TournamentMeleeAssignmentRepository $assignments,
        private TournamentLaneCatalog $lanes,
        private TournamentFormatPolicy $formats,
        private SuperMeleeDraw $draw,
    ) {
    }

    public function isExhausted(TournamentStage $stage): bool
    {
        $planned = $stage->intSetting('rounds');
        $rounds = $this->rounds($stage);
        if ($planned < 1 || count($rounds) < $planned) {
            return false;
        }
        foreach ($rounds as $round) {
            if (!$this->roundIsScored($round)) {
                return false;
            }
        }

        return true;
    }

    public function lastRoundIsScored(Tournament $tournament): bool
    {
        $rounds = [];
        foreach ($this->days->findForTournament($tournament) as $day) {
            if ($day->getPhase() === TournamentDayPhase::SUPER_MELEE) {
                $rounds[] = $day;
            }
        }
        if ($rounds === []) {
            return true;
        }

        return $this->roundIsScored($rounds[array_key_last($rounds)]);
    }

    public function generate(TournamentStage $stage): void
    {
        $planned = $stage->intSetting('rounds');
        if ($planned < 1) {
            throw new TournamentRuleException('format_not_ready', 'The number of rounds is missing.', 422);
        }
        $rounds = $this->rounds($stage);
        if (count($rounds) >= $planned) {
            throw new TournamentRuleException('tournament_complete', 'Every round is already generated.', 422);
        }
        if ($rounds !== [] && !$this->roundIsScored($rounds[array_key_last($rounds)])) {
            throw new TournamentRuleException('round_not_ready', 'Score every match of the current round before generating the next one.', 422);
        }
        $teamSize = $stage->intSetting('teamSize', 2);
        $players = $this->players($stage);
        $missing = $this->formats->missingPlayers(count($players), $teamSize);
        if ($missing > 0) {
            throw new TournamentRuleException(
                'melee_incomplete',
                sprintf('%d players are missing to form a match.', $missing),
                422,
                $missing,
            );
        }
        [$partners, $opponents, $byes] = $this->history($stage, array_keys($players));
        try {
            $arranged = $this->draw->arrange(array_keys($players), $teamSize, $partners, $opponents, $byes);
        } catch (\InvalidArgumentException) {
            throw new TournamentRuleException('invalid_settings', 'The round could not be drawn.', 422);
        }
        $this->assertComplete($arranged, array_keys($players), $teamSize);
        $this->persist($stage, count($rounds) + 1, $arranged, $players);
    }

    private function roundIsScored(\App\Entity\TournamentDay $day): bool
    {
        $played = $this->matches->findForDay($day);
        if ($played === []) {
            return false;
        }
        foreach ($played as $match) {
            $home = $match->getScore1();
            $away = $match->getScore2();
            if (!$match->isFinished() || $home === null || $away === null || $home === $away || $home < 0 || $home > 13 || $away < 0 || $away > 13) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<\App\Entity\TournamentDay>
     */
    private function rounds(TournamentStage $stage): array
    {
        $rounds = [];
        foreach ($this->days->findForTournament($stage->getTournament()) as $day) {
            if ($day->getStage()->getId() === $stage->getId()) {
                $rounds[] = $day;
            }
        }
        usort($rounds, static fn ($left, $right): int => $left->getNumber() <=> $right->getNumber());

        return $rounds;
    }

    /**
     * @return array<int, Player>
     */
    private function players(TournamentStage $stage): array
    {
        $players = [];
        foreach ($this->entries->findActiveForTournament($stage->getTournament()) as $entry) {
            $player = $entry->getPlayer();
            $players[(int) $player->getId()] = $player;
        }

        return $players;
    }

    /**
     * @param list<int> $playerIds
     * @return array{0: array<string, int>, 1: array<string, int>, 2: array<int, int>}
     */
    private function history(TournamentStage $stage, array $playerIds): array
    {
        /** @var array<int, array{home: list<int>, away: list<int>}> $matches */
        $matches = [];
        /** @var array<int, array<int, true>> $playingByDay */
        $playingByDay = [];
        foreach ($this->assignments->findForTournament($stage->getTournament()) as $assignment) {
            $match = $assignment->getMatch();
            $matchId = (int) $match->getId();
            $playerId = (int) $assignment->getPlayer()->getId();
            $side = $assignment->getSide() === 1 ? 'home' : 'away';
            $matches[$matchId][$side][] = $playerId;
            $playingByDay[(int) $match->getDay()->getId()][$playerId] = true;
        }
        $partners = [];
        $opponents = [];
        foreach ($matches as $match) {
            $this->rememberPairs($partners, $match['home'] ?? []);
            $this->rememberPairs($partners, $match['away'] ?? []);
            foreach ($match['home'] ?? [] as $home) {
                foreach ($match['away'] ?? [] as $away) {
                    $this->remember($opponents, $home, $away);
                }
            }
        }
        $byeCounts = [];
        foreach ($playingByDay as $playing) {
            foreach ($playerIds as $playerId) {
                if (!isset($playing[$playerId])) {
                    $byeCounts[$playerId] = ($byeCounts[$playerId] ?? 0) + 1;
                }
            }
        }

        return [$partners, $opponents, $byeCounts];
    }

    /**
     * @param list<array{home: list<int>, away: list<int>}> $arranged
     * @param list<int> $playerIds
     */
    private function assertComplete(array $arranged, array $playerIds, int $teamSize): void
    {
        $plan = (new SuperMeleeTable())->plan(count($playerIds), $teamSize);
        $seen = [];
        foreach ($arranged as $match) {
            $home = $match['home'];
            $away = $match['away'];
            if (!$this->sideIsPlayable($home) || !$this->sideIsPlayable($away) || array_intersect($home, $away) !== []) {
                throw new TournamentRuleException('invalid_settings', 'A generated team is incomplete.', 422);
            }
            foreach ([...$home, ...$away] as $playerId) {
                if (isset($seen[$playerId]) || !in_array($playerId, $playerIds, true)) {
                    throw new TournamentRuleException('invalid_settings', 'A player appears twice in the round.', 422);
                }
                $seen[$playerId] = true;
            }
        }
        $byes = array_diff($playerIds, array_keys($seen));
        if (count($byes) !== $plan['byes']) {
            throw new TournamentRuleException('invalid_settings', 'The round leaves the wrong number of players out.', 422);
        }
    }

    /**
     * @param list<int> $playerIds
     */
    private function sideIsPlayable(array $playerIds): bool
    {
        $count = count($playerIds);

        return $count >= 1 && $count <= 3;
    }

    /**
     * @param list<array{home: list<int>, away: list<int>}> $arranged
     * @param array<int, Player> $players
     */
    private function persist(TournamentStage $stage, int $number, array $arranged, array $players): void
    {
        $tournament = $stage->getTournament();
        $usable = $this->lanes->usableLaneNumbers($tournament->getNumberOfLanes(), $tournament->getExcludedLaneNumbers());
        if ($usable === []) {
            throw new TournamentRuleException('not_enough_lanes', 'There is no available lane.', 422);
        }
        $day = new \App\Entity\TournamentDay($stage, $number, TournamentDayPhase::SUPER_MELEE, $tournament->getExcludedLaneNumbers());
        $playing = [];
        foreach ($arranged as $sides) {
            foreach ([...$sides['home'], ...$sides['away']] as $playerId) {
                $playing[$playerId] = true;
            }
        }
        $byes = array_values(array_diff(array_keys($players), array_keys($playing)));
        sort($byes);
        $day->replaceByeTeamIds($byes);
        $this->entityManager->persist($day);
        $laneCount = count($usable);
        foreach ($arranged as $index => $sides) {
            $match = new TournamentMatch($day, $usable[$index % $laneCount], TournamentMatchPhase::SUPER_MELEE, false, null, $index + 1);
            $match->setWave(intdiv($index, $laneCount) + 1);
            $this->entityManager->persist($match);
            $this->persistSide($match, $sides['home'], 1, $players);
            $this->persistSide($match, $sides['away'], 2, $players);
        }
    }

    /**
     * @param list<int> $playerIds
     * @param array<int, Player> $players
     */
    private function persistSide(TournamentMatch $match, array $playerIds, int $side, array $players): void
    {
        foreach ($playerIds as $position => $playerId) {
            $this->entityManager->persist(new TournamentMeleeAssignment($match, $players[$playerId], $side, $position));
        }
    }

    /**
     * @param array<string, int> $counts
     * @param list<int> $playerIds
     */
    private function rememberPairs(array &$counts, array $playerIds): void
    {
        $count = count($playerIds);
        for ($left = 0; $left < $count; ++$left) {
            for ($right = $left + 1; $right < $count; ++$right) {
                $this->remember($counts, $playerIds[$left], $playerIds[$right]);
            }
        }
    }

    /**
     * @param array<string, int> $counts
     */
    private function remember(array &$counts, int $left, int $right): void
    {
        if ($left === $right) {
            return;
        }
        $key = $left < $right ? $left.'-'.$right : $right.'-'.$left;
        $counts[$key] = ($counts[$key] ?? 0) + 1;
    }
}
