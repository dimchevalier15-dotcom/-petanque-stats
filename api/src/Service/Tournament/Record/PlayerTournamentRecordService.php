<?php

declare(strict_types=1);

namespace App\Service\Tournament\Record;

use App\Dto\Response\PlayerTournamentEntryResponse;
use App\Dto\Response\PlayerTournamentMatchResponse;
use App\Dto\Response\PlayerTournamentRecordResponse;
use App\Dto\Response\TournamentResultResponse;
use App\Dto\Response\TournamentTeamPlayerResponse;
use App\Entity\Player;
use App\Entity\Tournament;
use App\Entity\TournamentMatch;
use App\Entity\TournamentStage;
use App\Entity\User;
use App\Enum\TournamentRegistration;
use App\Enum\TournamentStatus;
use App\Enum\TournamentSystem;
use App\Repository\PlayerRepository;
use App\Repository\TournamentMatchRepository;
use App\Repository\TournamentMeleeAssignmentRepository;
use App\Repository\TournamentRepository;
use App\Repository\TournamentStageRepository;
use App\Repository\TournamentTeamPlayerRepository;
use App\Service\PlayerItemMapper;
use App\Service\Tournament\SuperMeleeStandings;
use App\Service\Tournament\TournamentContext;
use App\Service\Tournament\TournamentParticipationService;

/**
 * Read only: everything is computed from the tournaments, nothing is stored.
 */
final class PlayerTournamentRecordService
{
    public function __construct(
        private PlayerRepository $players,
        private PlayerItemMapper $playerItems,
        private TournamentRepository $tournaments,
        private TournamentStageRepository $stages,
        private TournamentMatchRepository $matches,
        private TournamentTeamPlayerRepository $teamPlayers,
        private TournamentMeleeAssignmentRepository $meleeAssignments,
        private SuperMeleeStandings $superMeleeStandings,
        private StageStandingReader $standings,
        private TournamentOutcomeCalculator $outcomes,
        private TournamentParticipationService $participation,
        private TournamentContext $context,
        private PlayerTournamentMatchStatsReader $matchStats,
    ) {
    }

    public function recordFor(int $playerId, User $viewer): ?PlayerTournamentRecordResponse
    {
        $player = $this->players->find($playerId);
        if (!$player instanceof Player) {
            return null;
        }
        $entries = [];
        foreach ($this->tournaments->findStartedForPlayer($player) as $tournament) {
            $stages = $this->stages->findForTournament($tournament);
            $entry = $this->isSuperMelee($stages)
                ? $this->superMeleeEntry($tournament, $player)
                : $this->teamEntry($tournament, $stages, $player);
            if ($entry !== null) {
                $entry->viewerCanOpen = $this->context->isMember($viewer, $tournament);
                $entries[] = $entry;
            }
        }
        usort(
            $entries,
            static fn (PlayerTournamentEntryResponse $left, PlayerTournamentEntryResponse $right): int
                => [$right->date, $right->tournamentId] <=> [$left->date, $left->tournamentId],
        );
        $this->attachMatchStats($entries, (int) $player->getId());

        return new PlayerTournamentRecordResponse($this->playerItems->map($player), $entries);
    }

    /**
     * @param list<TournamentStage> $stages
     */
    private function teamEntry(Tournament $tournament, array $stages, Player $player): ?PlayerTournamentEntryResponse
    {
        $playerId = (int) $player->getId();
        $teams = [];
        $teamId = null;
        foreach ($this->teamPlayers->findForTournament($tournament) as $membership) {
            $id = (int) $membership->getTeam()->getId();
            $teams[$id][] = $membership->getPlayer();
            if ($membership->getPlayer()->getId() === $playerId) {
                $teamId = $id;
            }
        }
        if ($teamId === null) {
            return null;
        }
        $teammates = $this->others($teams[$teamId], $playerId);
        $matches = [];
        foreach ($this->matches->findPlayed($tournament) as $match) {
            $home = (int) $match->getTeam1()?->getId();
            $away = (int) $match->getTeam2()?->getId();
            if ($home === 0 || $away === 0 || ($home !== $teamId && $away !== $teamId)) {
                continue;
            }
            $atHome = $home === $teamId;
            $matches[] = $this->match($match, $atHome, $teammates, $this->responses($teams[$atHome ? $away : $home] ?? []));
        }
        $randomTeams = array_filter(
            $stages,
            static fn (TournamentStage $stage): bool => $stage->getSystem() === TournamentSystem::MELEE,
        ) !== [];

        $counted = $this->participation->countedFor($tournament, $player) ?? true;
        $standingStages = array_map($this->standings->read(...), $stages);
        $result = $this->teamResult($standingStages, $tournament, $teamId);
        $teamCount = count($teams);
        if ($tournament->getStatus() === TournamentStatus::FINISHED && $result !== null) {
            $teamCount = $this->outcomes->fieldSize($standingStages, $teamId) ?? $teamCount;
        }

        return $this->entry(
            $tournament,
            $counted && $tournament->getRegistration() !== TournamentRegistration::UNRECORDED,
            $counted,
            $randomTeams,
            count($teams[$teamId]),
            $teamCount,
            $teammates,
            $result,
            $matches,
            $tournament->getRegistration()->value,
        );
    }

    /**
     * Partners change at every round and the ranking is individual: kept in the history, left out of the stats.
     */
    private function superMeleeEntry(Tournament $tournament, Player $player): ?PlayerTournamentEntryResponse
    {
        $playerId = (int) $player->getId();
        $sides = $this->meleeAssignments->playersByMatch($tournament);
        $matches = [];
        foreach ($this->matches->findPlayed($tournament) as $match) {
            $matchSides = $sides[(int) $match->getId()] ?? [];
            foreach ($matchSides as $side => $players) {
                $ids = array_map(static fn (Player $player): int => (int) $player->getId(), $players);
                if (!in_array($playerId, $ids, true)) {
                    continue;
                }
                $matches[] = $this->match(
                    $match,
                    $side === 1,
                    $this->others($players, $playerId),
                    $this->responses($matchSides[$side === 1 ? 2 : 1] ?? []),
                );
            }
        }
        if ($matches === []) {
            return null;
        }

        $result = null;
        $teamCount = null;
        if ($tournament->getStatus() === TournamentStatus::FINISHED) {
            $ranks = [];
            foreach ($this->superMeleeStandings->rank($tournament) as $standing) {
                $ranks[$standing->teamId] = $standing->position;
            }
            $teamCount = count($ranks);
            $result = $this->outcomes->result([new StageStanding(array_keys($ranks), $ranks, false)], $playerId);
        }

        $counted = $this->participation->countedFor($tournament, $player) ?? true;

        return $this->entry($tournament, false, $counted, true, null, $teamCount, [], $result, $matches, $tournament->getRegistration()->value);
    }

    /**
     * @param list<StageStanding> $standingStages
     */
    private function teamResult(array $standingStages, Tournament $tournament, int $teamId): ?TournamentResultResponse
    {
        if ($tournament->getStatus() !== TournamentStatus::FINISHED) {
            return null;
        }

        return $this->outcomes->result($standingStages, $teamId);
    }

    /**
     * @param list<TournamentTeamPlayerResponse> $teammates
     * @param list<PlayerTournamentMatchResponse> $matches
     */
    private function entry(
        Tournament $tournament,
        bool $countsInStats,
        bool $participationCounted,
        bool $randomTeams,
        ?int $teamSize,
        ?int $teamCount,
        array $teammates,
        ?TournamentResultResponse $result,
        array $matches,
        string $registration,
    ): PlayerTournamentEntryResponse {
        return new PlayerTournamentEntryResponse(
            (int) $tournament->getId(),
            $tournament->getName(),
            ($tournament->getStartsAt() ?? $tournament->getCreatedAt())->format('Y-m-d'),
            $tournament->getStatus()->value,
            $countsInStats,
            $randomTeams,
            $teamSize,
            $teamCount,
            $teammates,
            $result,
            $matches,
            $registration,
            $participationCounted,
        );
    }

    /**
     * @param list<PlayerTournamentEntryResponse> $entries
     */
    private function attachMatchStats(array $entries, int $playerId): void
    {
        $matchIds = [];
        foreach ($entries as $entry) {
            foreach ($entry->matches as $match) {
                $matchIds[] = $match->id;
            }
        }
        $stats = $this->matchStats->forViewer($matchIds, $playerId);
        foreach ($entries as $entry) {
            foreach ($entry->matches as $match) {
                $row = $stats[$match->id] ?? null;
                if ($row === null) {
                    continue;
                }
                $match->statsGameId = $row['gameId'];
                $match->shootingRate = $row['shootingRate'];
                $match->pointingRate = $row['pointingRate'];
            }
        }
    }

    /**
     * @param list<TournamentTeamPlayerResponse> $partners
     * @param list<TournamentTeamPlayerResponse> $opponents
     */
    private function match(TournamentMatch $match, bool $atHome, array $partners, array $opponents): PlayerTournamentMatchResponse
    {
        return new PlayerTournamentMatchResponse(
            (int) $match->getId(),
            $match->getDay()->getStage()->getSystem()->value,
            $match->getDay()->getNumber(),
            $match->getPlayoffRound()?->value,
            (int) ($atHome ? $match->getScore1() : $match->getScore2()),
            (int) ($atHome ? $match->getScore2() : $match->getScore1()),
            $partners,
            $opponents,
        );
    }

    /**
     * @param list<Player> $players
     * @return list<TournamentTeamPlayerResponse>
     */
    private function others(array $players, int $playerId): array
    {
        return $this->responses(array_values(array_filter(
            $players,
            static fn (Player $player): bool => $player->getId() !== $playerId,
        )));
    }

    /**
     * The account id is not exposed: this page is visible to every signed-in user.
     *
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

    /**
     * @param list<TournamentStage> $stages
     */
    private function isSuperMelee(array $stages): bool
    {
        foreach ($stages as $stage) {
            if ($stage->getSystem() === TournamentSystem::SUPER_MELEE) {
                return true;
            }
        }

        return false;
    }
}
