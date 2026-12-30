<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Dto\Response\PlayerTournamentDayScoutResponse;
use App\Dto\Response\PlayerTournamentMatchResponse;
use App\Dto\Response\TournamentDayResponse;
use App\Dto\Response\TournamentDetailResponse;
use App\Dto\Response\TournamentMatchResponse;
use App\Dto\Response\TournamentTeamPlayerResponse;
use App\Entity\Player;
use App\Entity\Tournament;
use App\Entity\User;
use App\Repository\TournamentMeleeAssignmentRepository;

/** Finished matches of this tournament, from one side's point of view. */
final class PlayerTournamentDayHistory
{
    /** @var array<int, array<int, list<Player>>> */
    private array $meleeByMatch = [];

    public function __construct(
        private TournamentMeleeAssignmentRepository $meleeAssignments,
        private SuperMeleePlayerLabel $labels,
        private PlayerTournamentDayCareerDuels $careerDuels,
    ) {
    }

    /**
     * @return list<PlayerTournamentMatchResponse>
     */
    public function played(TournamentDetailResponse $detail, Tournament $tournament, Player $player): array
    {
        $this->loadMelee($detail, $tournament);

        return $this->historyOf($detail, $player);
    }

    /**
     * @return list<PlayerTournamentDayScoutResponse>
     */
    public function scout(
        TournamentDetailResponse $detail,
        Tournament $tournament,
        Player $player,
        ?TournamentMatchResponse $current,
        User $viewer,
    ): array {
        if ($current === null) {
            return [];
        }
        $this->loadMelee($detail, $tournament);
        if ($detail->viewerTeamId !== null) {
            return $this->teamScout($detail, $player, $current, $viewer);
        }

        return $this->meleeScout($detail, $player, $current, $viewer);
    }

    /**
     * @return list<PlayerTournamentDayScoutResponse>
     */
    private function teamScout(
        TournamentDetailResponse $detail,
        Player $player,
        TournamentMatchResponse $current,
        User $viewer,
    ): array {
        $opponentId = $current->team1->teamId === $detail->viewerTeamId
            ? $current->team2->teamId
            : $current->team1->teamId;
        $name = $current->team1->teamId === $opponentId ? $current->team1->name : $current->team2->name;
        if ($opponentId === null || $name === null || $name === '') {
            return [];
        }
        $results = $this->teamHistory($detail, $opponentId);
        $opponentIds = array_map(
            static fn (TournamentTeamPlayerResponse $member): int => $member->id,
            $this->teamPlayers($detail, $opponentId),
        );

        return [new PlayerTournamentDayScoutResponse(
            $name,
            $results,
            $this->careerDuels->against($viewer, $player, $opponentIds),
        )];
    }

    /**
     * @return list<PlayerTournamentDayScoutResponse>
     */
    private function meleeScout(
        TournamentDetailResponse $detail,
        Player $player,
        TournamentMatchResponse $current,
        User $viewer,
    ): array {
        $scouts = [];
        foreach ($this->opponentsOf($player, $current) as $opponent) {
            $scouts[] = new PlayerTournamentDayScoutResponse(
                $this->labels->of($opponent),
                $this->historyOf($detail, $opponent),
                $this->careerDuels->against($viewer, $player, [(int) $opponent->getId()]),
            );
        }

        return $scouts;
    }

    /**
     * @return list<PlayerTournamentMatchResponse>
     */
    private function historyOf(TournamentDetailResponse $detail, Player $player): array
    {
        if ($detail->viewerTeamId !== null || $this->teamIdOf($detail, $player) !== null) {
            $teamId = $this->teamIdOf($detail, $player);

            return $teamId === null ? [] : $this->teamHistory($detail, $teamId);
        }
        $matches = [];
        foreach ($this->finished($detail) as $row) {
            $entry = $this->entry($detail, $player, $row['day'], $row['match']);
            if ($entry !== null) {
                $matches[] = $entry;
            }
        }

        return $matches;
    }

    /**
     * @return list<PlayerTournamentMatchResponse>
     */
    private function teamHistory(TournamentDetailResponse $detail, int $teamId): array
    {
        $matches = [];
        foreach ($detail->days as $day) {
            foreach ($day->matches as $match) {
                if ($match->status !== 'finished' || $match->fictional || !$this->involvesTeam($match, $teamId)) {
                    continue;
                }
                $entry = $this->teamEntry($detail, $teamId, $day, $match);
                if ($entry !== null) {
                    $matches[] = $entry;
                }
            }
            if (in_array($teamId, $day->byeTeamIds, true)) {
                $matches[] = $this->byeEntry($day);
            }
        }

        return $matches;
    }

    private function byeEntry(TournamentDayResponse $day): PlayerTournamentMatchResponse
    {
        return new PlayerTournamentMatchResponse(
            -$day->id,
            $day->phase,
            $day->number,
            $day->playoffRound,
            0,
            0,
            [],
            [],
            bye: true,
        );
    }

    private function entry(
        TournamentDetailResponse $detail,
        Player $player,
        TournamentDayResponse $day,
        TournamentMatchResponse $match,
    ): ?PlayerTournamentMatchResponse {
        if ($detail->viewerTeamId !== null) {
            $teamId = $this->teamIdOf($detail, $player);
            if ($teamId === null || !$this->involvesTeam($match, $teamId)) {
                return null;
            }

            return $this->teamEntry($detail, $teamId, $day, $match);
        }
        $side = $this->sideOf($player, $match);
        if ($side === null || $match->score1 === null || $match->score2 === null) {
            return null;
        }
        $home = $side === 1;

        return $this->matchResponse(
            $day,
            $match,
            $home ? $match->score1 : $match->score2,
            $home ? $match->score2 : $match->score1,
            $this->others($this->meleeByMatch[$match->id][$side] ?? [], (int) $player->getId()),
            $this->responses($this->meleeByMatch[$match->id][$home ? 2 : 1] ?? []),
            $home ? $match->team2->name : $match->team1->name,
        );
    }

    private function teamEntry(
        TournamentDetailResponse $detail,
        int $teamId,
        TournamentDayResponse $day,
        TournamentMatchResponse $match,
    ): ?PlayerTournamentMatchResponse {
        if ($match->score1 === null || $match->score2 === null) {
            return null;
        }
        $home = $match->team1->teamId === $teamId;
        $partners = $this->teamPlayers($detail, $teamId);
        $opponents = $this->teamPlayers($detail, $home ? $match->team2->teamId : $match->team1->teamId);

        return $this->matchResponse(
            $day,
            $match,
            $home ? $match->score1 : $match->score2,
            $home ? $match->score2 : $match->score1,
            $partners,
            $opponents,
            $home ? $match->team2->name : $match->team1->name,
        );
    }

    /**
     * @param list<TournamentTeamPlayerResponse> $partners
     * @param list<TournamentTeamPlayerResponse> $opponents
     */
    private function matchResponse(
        TournamentDayResponse $day,
        TournamentMatchResponse $match,
        int $scoreFor,
        int $scoreAgainst,
        array $partners,
        array $opponents,
        ?string $opponentName = null,
    ): PlayerTournamentMatchResponse {
        return new PlayerTournamentMatchResponse(
            $match->id,
            $day->phase,
            $day->number,
            $match->playoffRound,
            $scoreFor,
            $scoreAgainst,
            $partners,
            $opponents,
            opponentName: $opponentName,
        );
    }

    /**
     * @return list<array{day: TournamentDayResponse, match: TournamentMatchResponse}>
     */
    private function finished(TournamentDetailResponse $detail): array
    {
        $rows = [];
        foreach ($detail->days as $day) {
            foreach ($day->matches as $match) {
                if ($match->status === 'finished' && !$match->fictional) {
                    $rows[] = ['day' => $day, 'match' => $match];
                }
            }
        }

        return $rows;
    }

    private function loadMelee(TournamentDetailResponse $detail, Tournament $tournament): void
    {
        $this->meleeByMatch = $detail->viewerTeamId === null
            ? $this->meleeAssignments->playersByMatch($tournament)
            : [];
    }

    private function teamIdOf(TournamentDetailResponse $detail, Player $player): ?int
    {
        foreach ($detail->teams as $team) {
            foreach ($team->players as $member) {
                if ($member->id === $player->getId()) {
                    return $team->id;
                }
            }
        }

        return $detail->viewerTeamId;
    }

    /**
     * @return list<TournamentTeamPlayerResponse>
     */
    private function teamPlayers(TournamentDetailResponse $detail, ?int $teamId): array
    {
        foreach ($detail->teams as $team) {
            if ($team->id === $teamId) {
                return $team->players;
            }
        }

        return [];
    }

    private function involvesTeam(TournamentMatchResponse $match, ?int $teamId): bool
    {
        return $teamId !== null && ($match->team1->teamId === $teamId || $match->team2->teamId === $teamId);
    }

    /**
     * @return list<Player>
     */
    private function opponentsOf(Player $player, TournamentMatchResponse $match): array
    {
        $side = $this->sideOf($player, $match);
        if ($side === null) {
            return [];
        }

        return $this->meleeByMatch[$match->id][$side === 1 ? 2 : 1] ?? [];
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

    /**
     * @param list<Player> $players
     * @return list<TournamentTeamPlayerResponse>
     */
    private function others(array $players, int $playerId): array
    {
        return $this->responses(array_values(array_filter(
            $players,
            static fn (Player $candidate): bool => $candidate->getId() !== $playerId,
        )));
    }

    /**
     * @param list<Player> $players
     * @return list<TournamentTeamPlayerResponse>
     */
    private function responses(array $players): array
    {
        return array_map(
            static fn (Player $player): TournamentTeamPlayerResponse => new TournamentTeamPlayerResponse(
                (int) $player->getId(),
                $player->getFirstName(),
                $player->getLastName(),
                $player->getNickname(),
                null,
            ),
            $players,
        );
    }
}
