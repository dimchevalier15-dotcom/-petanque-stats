<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Dto\Response\TournamentDayResponse;
use App\Dto\Response\TournamentDetailResponse;
use App\Dto\Response\TournamentMatchResponse;
use App\Dto\Response\TournamentMatchSideResponse;
use App\Dto\Response\TournamentMemberResponse;
use App\Dto\Response\TournamentStageResponse;
use App\Dto\Response\TournamentSummaryResponse;
use App\Dto\Response\TournamentTeamPlayerResponse;
use App\Dto\Response\TournamentTeamResponse;
use App\Dto\Response\CountryItem;
use App\Dto\Response\TournamentRankingResponse;
use App\Entity\Player;
use App\Entity\Tournament;
use App\Entity\TournamentDay;
use App\Entity\TournamentDayFakeTeam;
use App\Entity\TournamentMatch;
use App\Entity\TournamentStage;
use App\Entity\TournamentTeam;
use App\Entity\User;
use App\Enum\TournamentDayStatus;
use App\Enum\TournamentMatchPhase;
use App\Enum\TournamentStatus;
use App\Repository\TournamentDayRepository;
use App\Repository\TournamentMatchRepository;
use App\Repository\TournamentMeleeAssignmentRepository;
use App\Repository\TournamentMeleeEntryRepository;
use App\Repository\TournamentMemberRepository;
use App\Repository\TournamentStageRepository;
use App\Repository\TournamentTeamPlayerRepository;
use App\Repository\TournamentTeamRepository;
use App\Service\CountryService;
use App\Service\Tournament\Stage\StageOrchestrator;
use App\Service\Tournament\Stage\StageRoster;

final class TournamentViewFactory
{
    public function __construct(
        private TournamentTeamRepository $teams,
        private TournamentTeamPlayerRepository $teamPlayers,
        private TournamentMemberRepository $members,
        private TournamentDayRepository $days,
        private TournamentMatchRepository $matches,
        private TournamentLaneCatalog $lanes,
        private TournamentContext $context,
        private TournamentRoundCompletion $completion,
        private TournamentMeleeEntryRepository $meleeEntries,
        private TournamentMeleeAssignmentRepository $meleeAssignments,
        private SuperMeleePlayerLabel $meleeLabels,
        private TournamentStageRepository $stages,
        private StageOrchestrator $orchestrator,
        private TournamentDayDeletionPolicy $dayDeletion,
        private TournamentParticipationService $participation,
        private CountryService $countries,
        private StageRoster $stageRoster,
    ) {
    }

    public function summary(Tournament $tournament, ?User $user = null): TournamentSummaryResponse
    {
        $first = $this->stages->first($tournament);
        $viewerIsAdmin = false;
        $viewerParticipationCounted = null;
        if ($user instanceof User) {
            $viewerIsAdmin = $this->context->viewerIsAdmin($user, $tournament);
            $viewerParticipationCounted = $this->participation->countedForUser($tournament, $user);
        }

        return new TournamentSummaryResponse(
            (int) $tournament->getId(),
            $tournament->getName(),
            $tournament->getDescription(),
            $tournament->getStatus()->value,
            $first?->getSystem()->value ?? '',
            $tournament->getStartsAt()?->format('Y-m-d'),
            $tournament->getEndsAt()?->format('Y-m-d'),
            $tournament->getCreatedAt()->format(DATE_ATOM),
            $viewerIsAdmin,
            $viewerParticipationCounted,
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
            $this->participation->countedForUser($tournament, $user),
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
        ?bool $viewerParticipationCounted = null,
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
            $tournament->getRules(),
            $viewerIsAdmin,
            $viewerTeamId,
            $tournament->getStatus() !== TournamentStatus::FINISHED && $this->completion->isExhausted($tournament),
            $this->teamResponses($tournament),
            $members,
            $this->dayResponses($tournament, $viewerTeamId, $viewerIsAdmin),
            $this->ranking($tournament),
            $this->stageResponses($tournament),
            $this->days->countForTournament($tournament) > 0,
            $this->meleePlayerResponses($tournament),
            $tournament->getRegistration()->value,
            $viewerParticipationCounted,
            $this->countryItem($tournament),
            $summary->createdAt,
        );
    }

    private function countryItem(Tournament $tournament): ?CountryItem
    {
        $country = $tournament->getCountry();

        return $country === null ? null : $this->countries->toItem($country);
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
        return $this->orchestrator->ranking($tournament);
    }

    /**
     * @return list<TournamentStageResponse>
     */
    private function stageResponses(Tournament $tournament): array
    {
        $responses = [];
        foreach ($this->stages->findForTournament($tournament) as $stage) {
            $responses[] = new TournamentStageResponse(
                (int) $stage->getId(),
                $stage->getPosition(),
                $stage->getSystem()->value,
                $stage->getStatus()->value,
                $stage->getSettings(),
                $this->orchestrator->rankingFor($stage),
                $this->inheritedSeeds($stage),
            );
        }

        return $responses;
    }

    /**
     * The first stage keeps the seeding typed at registration.
     * Later stages inherit the finishing rank from the previous one (Swiss classement, etc.).
     *
     * @return list<array{teamId: int, seed: int}>
     */
    private function inheritedSeeds(TournamentStage $stage): array
    {
        if ($stage->getPosition() <= 1) {
            return [];
        }
        foreach ($this->stages->findForTournament($stage->getTournament()) as $candidate) {
            if ($candidate->getPosition() !== $stage->getPosition() - 1) {
                continue;
            }
            $seeds = [];
            $ranking = $this->orchestrator->rankingFor($candidate);
            foreach ($ranking->rows as $row) {
                $seeds[] = ['teamId' => $row->teamId, 'seed' => $row->position];
            }
            if ($seeds !== []) {
                return $seeds;
            }
            foreach ($ranking->groups as $group) {
                foreach ($group->rows as $row) {
                    $seeds[] = ['teamId' => $row->teamId, 'seed' => $row->position];
                }
            }
            if ($seeds !== []) {
                return $seeds;
            }
            break;
        }
        $seeds = [];
        foreach ($this->stageRoster->entries($stage) as $entry) {
            $seeds[] = ['teamId' => (int) $entry->getTeam()->getId(), 'seed' => $entry->getSeedRank()];
        }

        return $seeds;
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

    /**
     * @return list<TournamentTeamPlayerResponse>
     */
    private function meleePlayerResponses(Tournament $tournament): array
    {
        $first = $this->stages->first($tournament);
        if ($first === null || !$first->getSystem()->usesIndividualRoster()) {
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
                $entry->isWithdrawn(),
            );
        }

        return $responses;
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function meleeSideNames(Tournament $tournament): array
    {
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
        if ($match->getPhase() !== TournamentMatchPhase::SUPER_MELEE) {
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
            $readyToClose = $day->getStatus()->value !== 'closed';
            foreach ($this->matches->findForDay($day) as $match) {
                $matchId = (int) $match->getId();
                $names = $match->getPhase() === TournamentMatchPhase::SUPER_MELEE
                    ? ($meleeNames[$matchId] ?? ['', ''])
                    : null;
                $matches[] = $this->matchResponse($match, $viewerTeamId, $viewerIsAdmin, $names);
            }
            usort($matches, static function (TournamentMatchResponse $left, TournamentMatchResponse $right): int {
                if ($left->highlighted !== $right->highlighted) {
                    return $left->highlighted ? -1 : 1;
                }
                $leftThird = $left->playoffRound === 'third_place';
                $rightThird = $right->playoffRound === 'third_place';
                if ($leftThird !== $rightThird) {
                    return $leftThird ? 1 : -1;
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
                $this->dayDeletion->canDelete($tournament, $day),
                $matches,
                $day->getByeTeamIds(),
                $day->getExemptTeamIds(),
                $day->getBracketKey(),
                (int) $day->getStage()->getId(),
                $day->getDrawOrder(),
            );
        }

        return $responses;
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
            $this->side($match->getTeam1(), $match->getFakeTeam1()),
            $this->side($match->getTeam2(), $match->getFakeTeam2()),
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

    private function side(?TournamentTeam $team, ?TournamentDayFakeTeam $fakeTeam): TournamentMatchSideResponse
    {
        if ($team !== null) {
            return new TournamentMatchSideResponse((int) $team->getId(), null, $this->label($team), false, null, null);
        }
        if ($fakeTeam !== null) {
            return new TournamentMatchSideResponse(null, (int) $fakeTeam->getId(), $fakeTeam->getName(), true, null, null);
        }

        return new TournamentMatchSideResponse(null, null, null, false, null, null);
    }
}
