<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Dto\Response\TournamentDayResponse;
use App\Dto\Response\TournamentDetailResponse;
use App\Dto\Response\TournamentMatchResponse;
use App\Dto\Response\TournamentMatchSideResponse;
use App\Dto\Response\TournamentMemberResponse;
use App\Dto\Response\TournamentRankingGroupResponse;
use App\Dto\Response\TournamentRankingResponse;
use App\Dto\Response\TournamentStandingResponse;
use App\Dto\Response\TournamentSummaryResponse;
use App\Dto\Response\TournamentTeamPlayerResponse;
use App\Dto\Response\TournamentTeamResponse;
use App\Entity\Player;
use App\Entity\Tournament;
use App\Entity\TournamentDay;
use App\Entity\TournamentDayFakeTeam;
use App\Entity\TournamentMatch;
use App\Entity\TournamentTeam;
use App\Entity\User;
use App\Enum\TournamentDayPhase;
use App\Enum\TournamentStatus;
use App\Enum\TournamentDayStatus;
use App\Enum\TournamentFormat;
use App\Enum\TournamentMatchPhase;
use App\Repository\TournamentDayRepository;
use App\Repository\TournamentMatchRepository;
use App\Repository\TournamentMeleeAssignmentRepository;
use App\Repository\TournamentMeleeEntryRepository;
use App\Repository\TournamentMemberRepository;
use App\Repository\TournamentSlovakSlotRepository;
use App\Repository\TournamentTeamPlayerRepository;
use App\Repository\TournamentTeamRepository;

final class TournamentViewFactory
{
    public function __construct(
        private TournamentTeamRepository $teams,
        private TournamentTeamPlayerRepository $teamPlayers,
        private TournamentMemberRepository $members,
        private TournamentDayRepository $days,
        private TournamentMatchRepository $matches,
        private TournamentLaneCatalog $lanes,
        private TournamentRankingCalculator $ranking,
        private TournamentContext $context,
        private SwissStanding $swissStanding,
        private KnockoutPlaces $knockoutPlaces,
        private FullRankingRound $fullRanking,
        private TournamentRoundCompletion $completion,
        private TournamentSlovakSlotRepository $slovakSlots,
        private SlovakMastersRanking $slovakRanking,
        private TournamentMeleeEntryRepository $meleeEntries,
        private TournamentMeleeAssignmentRepository $meleeAssignments,
        private SuperMeleeStandings $meleeStandings,
        private SuperMeleePlayerLabel $meleeLabels,
    ) {
    }

    public function summary(Tournament $tournament): TournamentSummaryResponse
    {
        return new TournamentSummaryResponse(
            (int) $tournament->getId(),
            $tournament->getName(),
            $tournament->getDescription(),
            $tournament->getStatus()->value,
            $tournament->getFormat()->value,
            $tournament->getStartsAt()?->format('Y-m-d'),
            $tournament->getEndsAt()?->format('Y-m-d'),
        );
    }

    public function detail(User $user, Tournament $tournament): TournamentDetailResponse
    {
        $viewerIsAdmin = $this->context->viewerIsAdmin($user, $tournament);
        $viewerTeamId = $this->context->viewerTeamId($user, $tournament);
        $summary = $this->summary($tournament);

        return $this->buildDetailResponse(
            $tournament,
            $summary,
            $viewerIsAdmin,
            $viewerTeamId,
            $viewerIsAdmin ? $this->memberResponses($tournament) : null,
        );
    }

    public function publicDetail(Tournament $tournament): TournamentDetailResponse
    {
        $summary = $this->summary($tournament);

        return $this->buildDetailResponse($tournament, $summary, false, null, null);
    }

    /**
     * @param list<TournamentMemberResponse>|null $members
     */
    private function buildDetailResponse(
        Tournament $tournament,
        TournamentSummaryResponse $summary,
        bool $viewerIsAdmin,
        ?int $viewerTeamId,
        ?array $members,
    ): TournamentDetailResponse {
        return new TournamentDetailResponse(
            $summary->id,
            $tournament->getPublicUuid(),
            $summary->name,
            $summary->description,
            $summary->status,
            $summary->format,
            $summary->startsAt,
            $summary->endsAt,
            $tournament->getMinPlayersPerTeam(),
            $tournament->getMaxPlayersPerTeam(),
            $tournament->getPointsForWin(),
            $tournament->getPointsForDraw(),
            $tournament->drawsAllowed(),
            $tournament->getNumberOfLanes(),
            $tournament->getExcludedLaneNumbers(),
            $tournament->getSwissRounds(),
            $tournament->getPlayoffQualifiers(),
            $tournament->getRules(),
            $viewerIsAdmin,
            $viewerTeamId,
            $this->matches->hasPlayoffMatches($tournament),
            $tournament->getStatus() !== TournamentStatus::FINISHED && $this->completion->isExhausted($tournament),
            $this->teamResponses($tournament),
            $members,
            $this->dayResponses($tournament, $viewerTeamId, $viewerIsAdmin),
            $this->ranking($tournament),
            $tournament->getSlovakGroupCount(),
            $tournament->getSlovakTeamsPerGroup(),
            $tournament->getSlovakQualifiersPerGroup(),
            $tournament->getSlovakDistribution(),
            $tournament->getFormat() === TournamentFormat::SLOVAK_MASTERS && $this->days->countForTournament($tournament) > 0,
            $tournament->getMeleeRounds(),
            $this->meleePlayerResponses($tournament),
        );
    }

    public function day(TournamentDay $day, ?int $viewerTeamId, bool $viewerIsAdmin): TournamentDayResponse
    {
        $responses = $this->dayResponses($day->getTournament(), $viewerTeamId, $viewerIsAdmin);
        foreach ($responses as $response) {
            if ($response->id === (int) $day->getId()) {
                return $response;
            }
        }

        throw new TournamentNotFoundException();
    }

    public function match(TournamentMatch $match, ?int $viewerTeamId, bool $viewerIsAdmin): TournamentMatchResponse
    {
        return $this->matchResponse($match, $viewerTeamId, $viewerIsAdmin, $this->meleeNamesForMatch($match));
    }

    public function ranking(Tournament $tournament): TournamentRankingResponse
    {
        return match ($tournament->getFormat()) {
            TournamentFormat::SWISS_PLAYOFFS, TournamentFormat::IBA_SWISS => $this->swissRanking($tournament),
            TournamentFormat::KNOCKOUT => $this->knockoutRanking($tournament),
            TournamentFormat::MASTERS => $this->mastersRanking($tournament),
            TournamentFormat::SLOVAK_MASTERS => $this->slovakGroupRanking($tournament),
            TournamentFormat::KNOCKOUT_FULL_RANKING => $this->fullRankingRows($tournament),
            TournamentFormat::CHAMPIONSHIP_SINGLE_PLAYOFFS_8 => $this->championshipRanking($tournament),
            TournamentFormat::SUPER_MELEE => $this->meleeRanking($tournament),
        };
    }

    private function mastersRanking(Tournament $tournament): TournamentRankingResponse
    {
        $names = [];
        foreach ($this->teams->findForTournament($tournament) as $team) {
            $names[(int) $team->getId()] = $this->label($team);
        }
        $opening = null;
        $cross = null;
        $barrage = null;
        foreach ($this->days->findForTournament($tournament) as $day) {
            if ($day->getPhase() !== TournamentDayPhase::GROUP) {
                continue;
            }
            if ($day->getBracketKey() === 'masters-open') {
                $opening = $day;
            } elseif ($day->getBracketKey() === 'masters-cross') {
                $cross = $day;
            } elseif ($day->getBracketKey() === 'masters-barrage') {
                $barrage = $day;
            }
        }
        $order = $opening?->getDrawOrder() ?? [];
        $groups = [];
        $ranker = new MastersGroupRanking();
        for ($offset = 0; $offset + 3 < count($order); $offset += 4) {
            $teamIds = array_values(array_slice($order, $offset, 4));
            $index = intdiv($offset, 4);
            $matches = [
                ...$this->mastersMatches($opening, [2 * $index + 1 => 'opening', 2 * $index + 2 => 'opening']),
                ...$this->mastersMatches($cross, [2 * $index + 1 => 'winners', 2 * $index + 2 => 'losers']),
                ...$this->mastersMatches($barrage, [$index + 1 => 'barrage']),
            ];
            $rows = [];
            foreach ($ranker->rank($teamIds, $matches) as $row) {
                $rows[] = new TournamentStandingResponse(
                    $row['position'],
                    $row['teamId'],
                    $names[$row['teamId']] ?? (string) $row['teamId'],
                    $row['played'],
                    $row['wins'],
                    0,
                    $row['losses'],
                    $row['wins'],
                    $row['pointsFor'],
                    $row['pointsAgainst'],
                    $row['pointsFor'] - $row['pointsAgainst'],
                    false,
                    $row['qualified'],
                );
            }
            $groups[] = new TournamentRankingGroupResponse($index + 1, $rows, false);
        }

        return new TournamentRankingResponse([], false, $groups);
    }

    private function slovakGroupRanking(Tournament $tournament): TournamentRankingResponse
    {
        $names = [];
        foreach ($this->teams->findForTournament($tournament) as $team) {
            $names[(int) $team->getId()] = $this->label($team);
        }
        $byGroup = [];
        $tieBreak = [];
        foreach ($this->slovakSlots->findForTournament($tournament) as $slot) {
            $teamId = (int) $slot->getTeam()->getId();
            $byGroup[$slot->getGroupNumber()][] = $teamId;
            $tieBreak[$teamId] = $slot->getTieBreakOrder();
        }
        if ($byGroup === []) {
            return new TournamentRankingResponse([], false, []);
        }
        $matchesByGroup = [];
        foreach ($this->days->findForTournament($tournament) as $day) {
            if ($day->getBracketKey() !== 'slovak-rr') {
                continue;
            }
            foreach ($this->matches->findForDay($day) as $match) {
                $home = $match->getTeam1();
                $away = $match->getTeam2();
                if ($home === null || $away === null || !$match->hasScore()) {
                    continue;
                }
                $homeId = (int) $home->getId();
                $groupNumber = 0;
                foreach ($byGroup as $number => $teamIds) {
                    if (in_array($homeId, $teamIds, true)) {
                        $groupNumber = $number;
                    }
                }
                if ($groupNumber === 0) {
                    continue;
                }
                $matchesByGroup[$groupNumber][] = [$homeId, (int) $away->getId(), (int) $match->getScore1(), (int) $match->getScore2()];
            }
        }
        $qualifiers = $tournament->getSlovakQualifiersPerGroup() ?? 0;
        $groups = [];
        ksort($byGroup);
        foreach ($byGroup as $number => $teamIds) {
            $rows = [];
            foreach ($this->slovakRanking->rank($teamIds, $matchesByGroup[$number] ?? [], $tieBreak) as $row) {
                $rows[] = new TournamentStandingResponse(
                    $row['position'],
                    $row['teamId'],
                    $names[$row['teamId']] ?? (string) $row['teamId'],
                    $row['played'],
                    $row['wins'],
                    0,
                    $row['losses'],
                    $row['wins'],
                    $row['pointsFor'],
                    $row['pointsAgainst'],
                    $row['pointsDifference'],
                    false,
                    $row['position'] <= $qualifiers,
                );
            }
            $groups[] = new TournamentRankingGroupResponse($number, $rows, false);
        }

        return new TournamentRankingResponse([], false, $groups);
    }

    /**
     * @param array<int, string> $rolesBySlot
     * @return list<array{team1: int, team2: int, score1: int, score2: int, role: string}>
     */
    private function mastersMatches(?TournamentDay $day, array $rolesBySlot): array
    {
        if (!$day instanceof TournamentDay) {
            return [];
        }
        $matches = [];
        foreach ($this->matches->findForDay($day) as $match) {
            $slot = $match->getPlayoffSlot();
            $team1 = $match->getTeam1();
            $team2 = $match->getTeam2();
            if ($slot === null || !isset($rolesBySlot[$slot]) || $team1 === null || $team2 === null || !$match->hasScore()) {
                continue;
            }
            $matches[] = [
                'team1' => (int) $team1->getId(),
                'team2' => (int) $team2->getId(),
                'score1' => (int) $match->getScore1(),
                'score2' => (int) $match->getScore2(),
                'role' => $rolesBySlot[$slot],
            ];
        }

        return $matches;
    }

    private function championshipRanking(Tournament $tournament): TournamentRankingResponse
    {
        $teamInputs = [];
        foreach ($this->teams->findForTournament($tournament) as $team) {
            $teamInputs[] = new RankingTeamInput((int) $team->getId(), $this->label($team));
        }
        $matchInputs = [];
        foreach ($this->matches->findScoredChampionshipMatches($tournament) as $match) {
            $team1 = $match->getTeam1();
            $team2 = $match->getTeam2();
            if ($team1 === null || $team2 === null || !$match->hasScore()) {
                continue;
            }
            $matchInputs[] = new RankingMatchInput(
                (int) $team1->getId(),
                (int) $team2->getId(),
                (int) $match->getScore1(),
                (int) $match->getScore2(),
            );
        }
        $standings = $this->ranking->rank(
            $teamInputs,
            $matchInputs,
            $tournament->getPointsForWin(),
            $tournament->getPointsForDraw(),
        );
        $teamCount = count($standings);
        $qualifyCutoff = min(8, $teamCount);
        $canQualify = $teamCount >= 2;
        $tieUnresolved = false;
        $rows = [];
        foreach ($standings as $standing) {
            if ($standing->tieUnresolved) {
                $tieUnresolved = true;
            }
            $rows[] = new TournamentStandingResponse(
                $standing->position,
                $standing->teamId,
                $standing->teamName,
                $standing->played,
                $standing->wins,
                $standing->draws,
                $standing->losses,
                $standing->points,
                $standing->pointsFor,
                $standing->pointsAgainst,
                $standing->pointsDifference,
                $standing->tieUnresolved,
                $canQualify && $standing->position <= $qualifyCutoff,
            );
        }

        return new TournamentRankingResponse($rows, $tieUnresolved);
    }

    private function swissRanking(Tournament $tournament): TournamentRankingResponse
    {
        $names = $this->teamNames($tournament);
        $matches = [];
        $byes = [];
        $rounds = 0;
        $complete = true;
        foreach ($this->days->findForTournament($tournament) as $day) {
            if ($day->getPhase() !== TournamentDayPhase::SWISS) {
                continue;
            }
            ++$rounds;
            foreach ($day->getByeTeamIds() as $teamId) {
                $byes[] = $teamId;
            }
            foreach ($this->matches->findForDay($day) as $match) {
                if (!$match->hasScore() || $match->getTeam1() === null || $match->getTeam2() === null) {
                    $complete = false;
                    continue;
                }
                $matches[] = [
                    (int) $match->getTeam1()->getId(),
                    (int) $match->getTeam2()->getId(),
                    (int) $match->getScore1(),
                    (int) $match->getScore2(),
                ];
            }
        }
        $ranked = $this->swissStanding->rank(array_keys($names), $matches, $byes);
        $qualifiers = $tournament->getPlayoffQualifiers() ?? 0;
        $allRoundsScored = $complete && $rounds === (int) $tournament->getSwissRounds() && $rounds > 0;
        $cutoffTied = $allRoundsScored && $tournament->getFormat() === TournamentFormat::SWISS_PLAYOFFS
            && $this->swissStanding->cutoffTied($ranked, $qualifiers);
        $rows = [];
        foreach ($ranked as $index => $row) {
            $position = $index + 1;
            $rows[] = new TournamentStandingResponse(
                $position,
                $row['teamId'],
                $names[$row['teamId']] ?? '',
                $row['played'],
                $row['wins'],
                0,
                $row['losses'],
                $row['wins'],
                0,
                0,
                0,
                false,
                $allRoundsScored
                    && !$cutoffTied
                    && $tournament->getFormat() === TournamentFormat::SWISS_PLAYOFFS
                    && $position <= $qualifiers,
            );
        }

        return new TournamentRankingResponse($rows, $cutoffTied);
    }

    private function knockoutRanking(Tournament $tournament): TournamentRankingResponse
    {
        $names = $this->teamNames($tournament);
        $rounds = [];
        $current = [];
        $currentNumber = null;
        foreach ($this->days->findForTournament($tournament) as $day) {
            if ($day->getPhase() !== TournamentDayPhase::KNOCKOUT) {
                continue;
            }
            if ($currentNumber !== null && $day->getNumber() !== $currentNumber && $current !== []) {
                $rounds[] = $current;
                $current = [];
            }
            $currentNumber = $day->getNumber();
            $complete = true;
            $losers = [];
            foreach ($this->matches->findForDay($day) as $match) {
                $winner = $match->winnerTeam();
                $team1 = $match->getTeam1();
                $team2 = $match->getTeam2();
                if ($winner === null || $team1 === null || $team2 === null) {
                    $complete = false;
                    break;
                }
                $loser = $winner->getId() === $team1->getId() ? $team2 : $team1;
                $losers[] = ['winner' => (int) $winner->getId(), 'loser' => (int) $loser->getId()];
            }
            if ($complete && $losers !== []) {
                $current = array_merge($current, $losers);
            }
        }
        if ($current !== []) {
            $rounds[] = $current;
        }
        $places = $this->knockoutPlaces->places(array_keys($names), $rounds);
        asort($places);
        $rows = [];
        foreach ($places as $teamId => $position) {
            $rows[] = new TournamentStandingResponse(
                $position,
                $teamId,
                $names[$teamId] ?? '',
                0,
                $position === 1 ? 1 : 0,
                0,
                $position === 1 ? 0 : 1,
                0,
                0,
                0,
                0,
                false,
                false,
            );
        }

        return new TournamentRankingResponse($rows, false);
    }

    private function fullRankingRows(Tournament $tournament): TournamentRankingResponse
    {
        $names = $this->teamNames($tournament);
        $days = [];
        foreach ($this->days->findForTournament($tournament) as $day) {
            $key = $day->getBracketKey();
            if ($day->getPhase() === TournamentDayPhase::KNOCKOUT && $key !== null) {
                $days[$key] = $day;
            }
        }
        $places = [];
        if (isset($days['R'])) {
            $this->collectFullRankingPlaces($days, 'R', $days['R']->getDrawOrder(), $days['R']->getRankFrom() ?? 1, $places);
        }
        asort($places);
        $rows = [];
        foreach ($places as $teamId => $position) {
            $rows[] = new TournamentStandingResponse(
                $position,
                $teamId,
                $names[$teamId] ?? '',
                0,
                0,
                0,
                0,
                0,
                0,
                0,
                0,
                false,
                false,
            );
        }

        return new TournamentRankingResponse($rows, false);
    }

    /**
     * @param array<string, TournamentDay> $days
     * @param list<int> $teamIds
     * @param array<int, int> $places
     */
    private function collectFullRankingPlaces(array $days, string $key, array $teamIds, int $rankFrom, array &$places): void
    {
        if (count($teamIds) === 1) {
            $places[$teamIds[0]] = $rankFrom;

            return;
        }
        $day = $days[$key] ?? null;
        if (!$day instanceof TournamentDay) {
            return;
        }
        $winners = [];
        foreach ($this->matches->findForDay($day) as $match) {
            $winner = $match->winnerTeam();
            if ($winner === null) {
                return;
            }
            $winners[($match->getPlayoffSlot() ?? 1) - 1] = (int) $winner->getId();
        }
        if (count($winners) !== count($this->matches->findForDay($day))) {
            return;
        }
        ksort($winners);
        $split = $this->fullRanking->split($day->getDrawOrder(), array_values($winners), $day->getRankFrom() ?? $rankFrom);
        $this->collectFullRankingPlaces($days, $key.'/W', $split['upper'], $split['upperFrom'], $places);
        $this->collectFullRankingPlaces($days, $key.'/L', $split['lower'], $split['lowerFrom'], $places);
    }

    /**
     * @return array<int, string>
     */
    private function teamNames(Tournament $tournament): array
    {
        $names = [];
        foreach ($this->teams->findForTournament($tournament) as $team) {
            $names[(int) $team->getId()] = $this->label($team);
        }

        return $names;
    }

    /**
     * @return list<TournamentTeamResponse>
     */
    private function teamResponses(Tournament $tournament): array
    {
        $responses = [];
        foreach ($this->teams->findForTournament($tournament) as $team) {
            $responses[] = $this->teamResponse($team);
        }

        return $responses;
    }

    private function meleeRanking(Tournament $tournament): TournamentRankingResponse
    {
        $rows = [];
        foreach ($this->meleeStandings->rank($tournament) as $standing) {
            $rows[] = new TournamentStandingResponse(
                $standing->position,
                $standing->teamId,
                $standing->teamName,
                $standing->played,
                $standing->wins,
                $standing->draws,
                $standing->losses,
                $standing->points,
                $standing->pointsFor,
                $standing->pointsAgainst,
                $standing->pointsDifference,
                $standing->tieUnresolved,
                false,
            );
        }

        return new TournamentRankingResponse($rows, false);
    }

    /**
     * @return list<TournamentTeamPlayerResponse>
     */
    private function meleePlayerResponses(Tournament $tournament): array
    {
        if ($tournament->getFormat() !== TournamentFormat::SUPER_MELEE) {
            return [];
        }
        $responses = [];
        foreach ($this->meleeEntries->findForTournament($tournament) as $entry) {
            $player = $entry->getPlayer();
            $responses[] = new TournamentTeamPlayerResponse(
                (int) $player->getId(),
                $player->getFirstName(),
                $player->getLastName(),
                $player->getNickname(),
                $player->getUser()?->getId(),
            );
        }

        return $responses;
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function meleeSideNames(Tournament $tournament): array
    {
        if ($tournament->getFormat() !== TournamentFormat::SUPER_MELEE) {
            return [];
        }
        $names = [];
        foreach ($this->meleeAssignments->playersByMatch($tournament) as $matchId => $sides) {
            $names[$matchId] = [
                $this->joinMeleePlayers($sides[1] ?? []),
                $this->joinMeleePlayers($sides[2] ?? []),
            ];
        }

        return $names;
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function meleeNamesForMatch(TournamentMatch $match): ?array
    {
        if ($match->getPhase() !== TournamentMatchPhase::MELEE) {
            return null;
        }
        $sides = $this->meleeAssignments->playersForMatch($match);

        return [
            $this->joinMeleePlayers($sides[1] ?? []),
            $this->joinMeleePlayers($sides[2] ?? []),
        ];
    }

    /**
     * @param list<Player> $players
     */
    private function joinMeleePlayers(array $players): string
    {
        $labels = [];
        foreach ($players as $player) {
            $labels[] = $this->meleeLabels->of($player);
        }

        return implode(' / ', $labels);
    }

    private function label(TournamentTeam $team): string
    {
        if (trim($team->getName()) !== '') {
            return $team->getName();
        }
        $players = [];
        foreach ($this->teamPlayers->findForTeam($team) as $membership) {
            $players[] = $membership->getPlayer();
        }

        return $team->displayName($players);
    }

    public function teamResponse(TournamentTeam $team): TournamentTeamResponse
    {
        $players = [];
        $playerEntities = [];
        foreach ($this->teamPlayers->findForTeam($team) as $membership) {
            $player = $membership->getPlayer();
            $playerEntities[] = $player;
            $players[] = new TournamentTeamPlayerResponse(
                (int) $player->getId(),
                $player->getFirstName(),
                $player->getLastName(),
                $player->getNickname(),
                $player->getUser()?->getId(),
            );
        }

        return new TournamentTeamResponse(
            (int) $team->getId(),
            $team->displayName($playerEntities),
            $players,
            $team->getName(),
            $team->getSeedingWeight(),
        );
    }

    /**
     * @return list<TournamentMemberResponse>
     */
    private function memberResponses(Tournament $tournament): array
    {
        $responses = [];
        foreach ($this->members->findForTournament($tournament) as $member) {
            $responses[] = new TournamentMemberResponse(
                (int) $member->getUser()->getId(),
                $member->getUser()->getEmail(),
                $member->isAdmin(),
                $member->getCreatedAt()->format(DATE_ATOM),
            );
        }

        return $responses;
    }

    /**
     * @return list<TournamentDayResponse>
     */
    private function dayResponses(Tournament $tournament, ?int $viewerTeamId, bool $viewerIsAdmin): array
    {
        $meleeNames = $this->meleeSideNames($tournament);
        $responses = [];
        foreach ($this->days->findForTournament($tournament) as $day) {
            $matches = [];
            $readyToClose = $day->getPhase() !== TournamentDayPhase::CATCH_UP
                && $day->getStatus()->value !== 'closed';
            foreach ($this->matches->findForDay($day) as $match) {
                $matchId = (int) $match->getId();
                $names = $match->getPhase() === TournamentMatchPhase::MELEE
                    ? ($meleeNames[$matchId] ?? ['', ''])
                    : null;
                $matches[] = $this->matchResponse($match, $viewerTeamId, $viewerIsAdmin, $names);
            }
            usort($matches, static function (TournamentMatchResponse $left, TournamentMatchResponse $right): int {
                if ($left->highlighted !== $right->highlighted) {
                    return $left->highlighted ? -1 : 1;
                }

                return [$left->wave, $left->laneNumber] <=> [$right->wave, $right->laneNumber];
            });
            $responses[] = new TournamentDayResponse(
                (int) $day->getId(),
                $day->getNumber(),
                $day->getPhase()->value,
                $day->getStatus()->value,
                $day->getPlayoffRound()?->value,
                $day->getClosedAt()?->format(DATE_ATOM),
                $day->getExcludedLaneNumbers(),
                $this->lanes->usableLaneNumbers($tournament->getNumberOfLanes(), $day->getExcludedLaneNumbers()),
                $readyToClose && $matches !== [],
                $this->dayIsDeletable($tournament, $day),
                $matches,
                $day->getByeTeamIds(),
                $day->getExemptTeamIds(),
                $day->getBracketKey(),
            );
        }

        return $responses;
    }

    private function dayIsDeletable(Tournament $tournament, TournamentDay $day): bool
    {
        if ($day->getPhase() !== TournamentDayPhase::CHAMPIONSHIP) {
            return false;
        }
        if ($day->getStatus() !== TournamentDayStatus::GENERATED) {
            return false;
        }
        if ($this->matches->hasPlayoffMatches($tournament)) {
            return false;
        }
        foreach ($this->matches->findForDay($day) as $match) {
            if ($match->hasScore()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array{0: string, 1: string}|null $meleeNames
     */
    private function matchResponse(
        TournamentMatch $match,
        ?int $viewerTeamId,
        bool $viewerIsAdmin,
        ?array $meleeNames = null,
    ): TournamentMatchResponse {
        if ($meleeNames !== null) {
            $canScore = $meleeNames[0] !== '' && $meleeNames[1] !== '' && $viewerIsAdmin;

            return new TournamentMatchResponse(
                (int) $match->getId(),
                new TournamentMatchSideResponse(null, null, $meleeNames[0], false, null, null),
                new TournamentMatchSideResponse(null, null, $meleeNames[1], false, null, null),
                $match->getScore1(),
                $match->getScore2(),
                $match->getLaneNumber(),
                $match->getStatus()->value,
                $match->isFictional(),
                $match->getPhase()->value,
                $match->getPlayoffRound()?->value,
                $match->getPlayoffSlot(),
                false,
                $canScore,
                $match->getWave(),
            );
        }
        $team1Id = $match->getTeam1()?->getId();
        $team2Id = $match->getTeam2()?->getId();
        $highlighted = $viewerTeamId !== null && ($viewerTeamId === $team1Id || $viewerTeamId === $team2Id);
        $leftReady = $match->getTeam1() !== null || $match->getFakeTeam1() !== null;
        $rightReady = $match->getTeam2() !== null || $match->getFakeTeam2() !== null;
        $dayClosed = $match->getDay()->getStatus() === TournamentDayStatus::CLOSED;
        $canScore = $leftReady && $rightReady && ($viewerIsAdmin || ($highlighted && !$dayClosed));

        return new TournamentMatchResponse(
            (int) $match->getId(),
            $this->side($match->getTeam1(), $match->getFakeTeam1(), $match->getHomeSourceMatch()),
            $this->side($match->getTeam2(), $match->getFakeTeam2(), $match->getAwaySourceMatch()),
            $match->getScore1(),
            $match->getScore2(),
            $match->getLaneNumber(),
            $match->getStatus()->value,
            $match->isFictional(),
            $match->getPhase()->value,
            $match->getPlayoffRound()?->value,
            $match->getPlayoffSlot(),
            $highlighted,
            $canScore,
            $match->getWave(),
        );
    }

    private function side(
        ?TournamentTeam $team,
        ?TournamentDayFakeTeam $fakeTeam,
        ?TournamentMatch $source,
    ): TournamentMatchSideResponse {
        if ($team !== null) {
            return new TournamentMatchSideResponse((int) $team->getId(), null, $this->label($team), false, null, null);
        }
        if ($fakeTeam !== null) {
            return new TournamentMatchSideResponse(null, (int) $fakeTeam->getId(), $fakeTeam->getName(), true, null, null);
        }
        if ($source !== null && $source->getPhase() === TournamentMatchPhase::PLAYOFF) {
            return new TournamentMatchSideResponse(
                null,
                null,
                null,
                false,
                $source->getPlayoffRound()?->value,
                $source->getPlayoffSlot(),
            );
        }

        return new TournamentMatchSideResponse(null, null, null, false, null, null);
    }
}
