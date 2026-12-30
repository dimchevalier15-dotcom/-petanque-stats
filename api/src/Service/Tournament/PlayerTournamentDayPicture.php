<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Dto\Response\PlayerTournamentDayHeadToHeadResponse;
use App\Dto\Response\PlayerTournamentDayResponse;
use App\Dto\Response\PlayerTournamentDayStandingResponse;
use App\Dto\Response\TournamentDayResponse;
use App\Dto\Response\TournamentDetailResponse;
use App\Dto\Response\TournamentMatchResponse;
use App\Dto\Response\TournamentRankingResponse;
use App\Dto\Response\TournamentStandingResponse;
use App\Entity\Player;
use App\Entity\Tournament;
use App\Entity\User;
use App\Repository\TournamentMeleeAssignmentRepository;
use App\Repository\TournamentTeamPlayerRepository;

/** Builds the player's match-day card from a tournament detail already loaded. */
final class PlayerTournamentDayPicture
{
    /** @var array<int, array<int, list<Player>>> */
    private array $meleeByMatch = [];

    public function __construct(
        private TournamentTeamPlayerRepository $teamPlayers,
        private TournamentMeleeAssignmentRepository $meleeAssignments,
        private SuperMeleePlayerLabel $labels,
        private PlayerTournamentDayHistory $history,
        private PlayerTournamentDayVersusBuilder $versus,
    ) {
    }

    public function build(TournamentDetailResponse $detail, Tournament $tournament, Player $player, User $viewer): PlayerTournamentDayResponse
    {
        $this->meleeByMatch = $detail->viewerTeamId === null
            ? $this->meleeAssignments->playersByMatch($tournament)
            : [];
        $picked = $this->pickMatch($detail, $player);
        $match = $picked['match'];
        $day = $picked['day'];
        $sides = $match === null ? [[], [], null, null] : $this->sides($detail, $tournament, $player, $match);

        return new PlayerTournamentDayResponse(
            $detail->id,
            $detail->name,
            $detail->status,
            $picked['state'],
            $day?->number,
            $match?->phase ?? $day?->phase,
            $match?->playoffRound ?? $day?->playoffRound,
            $match?->laneNumber,
            $sides[0],
            $sides[1],
            $sides[2],
            $sides[3],
            $this->standing($detail, $player),
            $match === null ? null : $this->headToHead($detail, $player, $match),
            $this->history->played($detail, $tournament, $player),
            $this->history->scout($detail, $tournament, $player, $match, $viewer),
            $this->currentDay($day, $match),
            $this->versus->teams($detail, $day?->stageId),
            $detail->meleePlayers,
            $detail->viewerTeamId,
        );
    }

    private function currentDay(?TournamentDayResponse $day, ?TournamentMatchResponse $match): ?TournamentDayResponse
    {
        if ($day === null || $match === null || $match->laneNumber === null) {
            return null;
        }

        return new TournamentDayResponse(
            $day->id,
            $day->number,
            $day->phase,
            $day->status,
            $day->playoffRound,
            $day->closedAt,
            $day->excludedLaneNumbers,
            $day->usableLaneNumbers,
            $day->readyToClose,
            $day->deletable,
            [$match],
            [],
            [],
            $day->bracketKey,
            $day->stageId,
            $day->drawOrder,
        );
    }

    /**
     * @return array{day: ?TournamentDayResponse, match: ?TournamentMatchResponse, state: string}
     */
    private function pickMatch(TournamentDetailResponse $detail, Player $player): array
    {
        $mine = $this->playerMatches($detail, $player);
        foreach (['in_progress', 'scheduled'] as $status) {
            foreach ($mine as $row) {
                if ($row['match']->status === $status && !$row['match']->fictional) {
                    return [...$row, 'state' => $status];
                }
            }
        }
        $rest = $this->restState($detail);
        if ($rest !== null) {
            return ['day' => $rest['day'], 'match' => null, 'state' => $rest['state']];
        }
        $last = $mine === [] ? null : $mine[array_key_last($mine)];
        if ($last !== null) {
            return [...$last, 'state' => 'finished'];
        }
        $latest = $detail->days === [] ? null : $detail->days[array_key_last($detail->days)];

        return ['day' => $latest, 'match' => null, 'state' => 'waiting'];
    }

    /**
     * @return list<array{day: TournamentDayResponse, match: TournamentMatchResponse}>
     */
    private function playerMatches(TournamentDetailResponse $detail, Player $player): array
    {
        $mine = [];
        foreach ($detail->days as $day) {
            foreach ($day->matches as $match) {
                if ($this->plays($detail, $player, $match)) {
                    $mine[] = ['day' => $day, 'match' => $match];
                }
            }
        }

        return $mine;
    }

    /**
     * @return array{day: TournamentDayResponse, state: string}|null
     */
    private function restState(TournamentDetailResponse $detail): ?array
    {
        $teamId = $detail->viewerTeamId;
        $day = $detail->days === [] ? null : $detail->days[array_key_last($detail->days)];
        if ($teamId === null || $day === null) {
            return null;
        }
        if (in_array($teamId, $day->byeTeamIds, true)) {
            return ['day' => $day, 'state' => 'bye'];
        }
        if (in_array($teamId, $day->exemptTeamIds, true)) {
            return ['day' => $day, 'state' => 'exempt'];
        }

        return null;
    }

    private function plays(TournamentDetailResponse $detail, Player $player, TournamentMatchResponse $match): bool
    {
        if ($detail->viewerTeamId !== null) {
            return $match->highlighted;
        }

        return $this->sideOf($player, $match) !== null;
    }

    /**
     * @return array{0: list<string>, 1: list<string>, 2: ?int, 3: ?int}
     */
    private function sides(
        TournamentDetailResponse $detail,
        Tournament $tournament,
        Player $player,
        TournamentMatchResponse $match,
    ): array {
        if ($detail->viewerTeamId === null) {
            return $this->meleeSides($player, $match);
        }
        $home = $match->team1->teamId === $detail->viewerTeamId;
        $opponent = $home ? $match->team2->name : $match->team1->name;

        return [
            $this->teammateNames($tournament, $player),
            $opponent === null || $opponent === '' ? [] : [$opponent],
            $home ? $match->score1 : $match->score2,
            $home ? $match->score2 : $match->score1,
        ];
    }

    /**
     * @return array{0: list<string>, 1: list<string>, 2: ?int, 3: ?int}
     */
    private function meleeSides(Player $player, TournamentMatchResponse $match): array
    {
        $home = $this->sideOf($player, $match) === 1;
        $partners = [];
        foreach ($this->meleeByMatch[$match->id][$home ? 1 : 2] ?? [] as $teammate) {
            if ($teammate->getId() !== $player->getId()) {
                $partners[] = $this->labels->of($teammate);
            }
        }
        $opponents = [];
        foreach ($this->meleeByMatch[$match->id][$home ? 2 : 1] ?? [] as $opponent) {
            $opponents[] = $this->labels->of($opponent);
        }

        return [$partners, $opponents, $home ? $match->score1 : $match->score2, $home ? $match->score2 : $match->score1];
    }

    /**
     * @return list<string>
     */
    private function teammateNames(Tournament $tournament, Player $player): array
    {
        $membership = $this->teamPlayers->findOneByTournamentAndPlayer($tournament, $player);
        if ($membership === null) {
            return [];
        }
        $names = [];
        foreach ($this->teamPlayers->findForTeam($membership->getTeam()) as $row) {
            if ($row->getPlayer()->getId() !== $player->getId()) {
                $names[] = $this->labels->of($row->getPlayer());
            }
        }

        return $names;
    }

    private function standing(TournamentDetailResponse $detail, Player $player): ?PlayerTournamentDayStandingResponse
    {
        $id = $detail->viewerTeamId ?? (int) $player->getId();
        foreach ($this->standingRows($detail->ranking) as $row) {
            if ($row->teamId === $id) {
                return new PlayerTournamentDayStandingResponse($row->position, $row->played, $row->wins);
            }
        }

        return null;
    }

    /**
     * @return list<TournamentStandingResponse>
     */
    private function standingRows(TournamentRankingResponse $ranking): array
    {
        if ($ranking->groups === []) {
            return $ranking->rows;
        }
        $rows = [];
        foreach ($ranking->groups as $group) {
            foreach ($group->rows as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function headToHead(
        TournamentDetailResponse $detail,
        Player $player,
        TournamentMatchResponse $current,
    ): ?PlayerTournamentDayHeadToHeadResponse {
        $won = 0;
        $lost = 0;
        foreach ($this->playerMatches($detail, $player) as $row) {
            $match = $row['match'];
            if ($match->id === $current->id || $match->status !== 'finished' || $match->fictional) {
                continue;
            }
            if (!$this->sameOpponents($detail, $player, $current, $match)) {
                continue;
            }
            $score = $this->scoreFor($detail, $player, $match);
            if ($score === null || $score[0] === $score[1]) {
                continue;
            }
            $score[0] > $score[1] ? ++$won : ++$lost;
        }

        return $won + $lost === 0 ? null : new PlayerTournamentDayHeadToHeadResponse($won, $lost);
    }

    private function sameOpponents(
        TournamentDetailResponse $detail,
        Player $player,
        TournamentMatchResponse $current,
        TournamentMatchResponse $other,
    ): bool {
        if ($detail->viewerTeamId !== null) {
            $opponent = $current->team1->teamId === $detail->viewerTeamId
                ? $current->team2->teamId
                : $current->team1->teamId;

            return $other->team1->teamId === $opponent || $other->team2->teamId === $opponent;
        }
        $currentOpponents = $this->opponentIds($player, $current);
        $otherOpponents = $this->opponentIds($player, $other);

        return $currentOpponents !== [] && array_intersect($currentOpponents, $otherOpponents) !== [];
    }

    /**
     * @return list<int>
     */
    private function opponentIds(Player $player, TournamentMatchResponse $match): array
    {
        $side = $this->sideOf($player, $match);
        if ($side === null) {
            return [];
        }
        $ids = [];
        foreach ($this->meleeByMatch[$match->id][$side === 1 ? 2 : 1] ?? [] as $opponent) {
            $ids[] = (int) $opponent->getId();
        }

        return $ids;
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function scoreFor(TournamentDetailResponse $detail, Player $player, TournamentMatchResponse $match): ?array
    {
        if ($match->score1 === null || $match->score2 === null) {
            return null;
        }
        if ($detail->viewerTeamId !== null) {
            $home = $match->team1->teamId === $detail->viewerTeamId;

            return [$home ? $match->score1 : $match->score2, $home ? $match->score2 : $match->score1];
        }
        $home = $this->sideOf($player, $match) === 1;

        return [$home ? $match->score1 : $match->score2, $home ? $match->score2 : $match->score1];
    }

    private function sideOf(Player $player, TournamentMatchResponse $match): ?int
    {
        foreach ($this->meleeByMatch[$match->id] ?? [] as $side => $players) {
            foreach ($players as $assigned) {
                if ($assigned->getId() === $player->getId()) {
                    return (int) $side;
                }
            }
        }

        return null;
    }
}
