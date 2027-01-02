<?php

declare(strict_types=1);

namespace App\Service\Tournament\Record;

use App\Entity\Player;
use App\Entity\Tournament;
use App\Enum\TournamentRegistration;
use App\Enum\TournamentStatus;
use App\Enum\TournamentSystem;
use App\Repository\TournamentMatchRepository;
use App\Repository\TournamentMeleeEntryRepository;
use App\Repository\TournamentRepository;
use App\Repository\TournamentStageRepository;
use App\Repository\TournamentTeamPlayerRepository;

/** Loads only scores and filters: no partners, standings or linked stats. */
final class PlayerTournamentHighlightsLoader
{
    public function __construct(
        private TournamentRepository $tournaments,
        private TournamentStageRepository $stages,
        private TournamentTeamPlayerRepository $teamPlayers,
        private TournamentMeleeEntryRepository $meleeEntries,
        private TournamentMatchRepository $matches,
    ) {
    }

    /**
     * @return list<array{tournamentId: int, date: string, matchId: int, scoreFor: int, scoreAgainst: int, playoffRound: ?string, finished: bool}>
     */
    public function matchesFor(Player $player, PlayerTournamentInteractionsFilter $filter): array
    {
        $tournaments = $this->eligible($player, $filter);
        $ids = array_map(static fn (Tournament $tournament): int => (int) $tournament->getId(), $tournaments);
        $superMelee = $this->superMeleeIds($ids);
        $memberships = $this->memberships($player, $ids);
        $countedMelee = $this->countedMelee($player, $ids);
        $teamIds = [];
        $kept = [];
        foreach ($tournaments as $tournament) {
            $id = (int) $tournament->getId();
            if (isset($superMelee[$id])) {
                continue;
            }
            $membership = $memberships[$id] ?? null;
            $counted = $membership['counted'] ?? ($countedMelee[$id] ?? true);
            if (!$counted) {
                continue;
            }
            $teamId = $membership['teamId'] ?? null;
            if ($teamId === null) {
                continue;
            }
            if ($filter->teamSize !== null && ($membership['teamSize'] ?? null) !== $filter->teamSize) {
                continue;
            }
            $teamIds[$teamId] = $teamId;
            $kept[$id] = $tournament;
        }

        return $this->rows($kept, array_values($teamIds), $memberships);
    }

    /**
     * @return list<Tournament>
     */
    private function eligible(Player $player, PlayerTournamentInteractionsFilter $filter): array
    {
        $allowed = array_map(
            static fn (TournamentRegistration $registration): string => $registration->value,
            $filter->registrations,
        );
        $kept = [];
        foreach ($this->tournaments->findStartedForPlayer($player) as $tournament) {
            $date = ($tournament->getStartsAt() ?? $tournament->getCreatedAt())->format('Y-m-d');
            $season = (int) substr($date, 0, 4);
            if ($filter->season !== null && $season !== $filter->season) {
                continue;
            }
            if (!in_array($tournament->getRegistration()->value, $allowed, true)) {
                continue;
            }
            $kept[] = $tournament;
        }

        return $kept;
    }

    /**
     * @param list<int> $tournamentIds
     * @return array<int, true>
     */
    private function superMeleeIds(array $tournamentIds): array
    {
        $ids = [];
        foreach ($this->stages->findForTournamentIds($tournamentIds) as $stage) {
            if ($stage->getSystem() === TournamentSystem::SUPER_MELEE) {
                $ids[(int) $stage->getTournament()->getId()] = true;
            }
        }

        return $ids;
    }

    /**
     * @param list<int> $tournamentIds
     * @return array<int, array{teamId: int, counted: bool, teamSize: int}>
     */
    private function memberships(Player $player, array $tournamentIds): array
    {
        $rows = $this->teamPlayers->findForPlayerInTournaments($player, $tournamentIds);
        $teamIds = [];
        foreach ($rows as $row) {
            $teamIds[] = (int) $row->getTeam()->getId();
        }
        $sizes = $this->teamPlayers->countByTeamIds($teamIds);
        $memberships = [];
        foreach ($rows as $row) {
            $teamId = (int) $row->getTeam()->getId();
            $memberships[(int) $row->getTournament()->getId()] = [
                'teamId' => $teamId,
                'counted' => $row->isCounted(),
                'teamSize' => $sizes[$teamId] ?? 0,
            ];
        }

        return $memberships;
    }

    /**
     * @param list<int> $tournamentIds
     * @return array<int, bool>
     */
    private function countedMelee(Player $player, array $tournamentIds): array
    {
        $counted = [];
        foreach ($this->meleeEntries->findForPlayerInTournaments($player, $tournamentIds) as $entry) {
            $counted[(int) $entry->getTournament()->getId()] = $entry->isCounted();
        }

        return $counted;
    }

    /**
     * @param array<int, Tournament> $tournaments
     * @param list<int> $teamIds
     * @param array<int, array{teamId: int, counted: bool, teamSize: int}> $memberships
     * @return list<array{tournamentId: int, date: string, matchId: int, scoreFor: int, scoreAgainst: int, playoffRound: ?string, finished: bool}>
     */
    private function rows(array $tournaments, array $teamIds, array $memberships): array
    {
        $ids = array_keys($tournaments);
        $rows = [];
        foreach ($this->matches->findPlayedForTeams($ids, $teamIds) as $match) {
            $tournamentId = (int) $match->getTournament()->getId();
            $tournament = $tournaments[$tournamentId] ?? null;
            $teamId = $memberships[$tournamentId]['teamId'] ?? null;
            $score1 = $match->getScore1();
            $score2 = $match->getScore2();
            if ($tournament === null || $teamId === null || $score1 === null || $score2 === null) {
                continue;
            }
            $home = (int) $match->getTeam1()?->getId() === $teamId;
            $away = (int) $match->getTeam2()?->getId() === $teamId;
            if (!$home && !$away) {
                continue;
            }
            $rows[] = [
                'tournamentId' => $tournamentId,
                'date' => ($tournament->getStartsAt() ?? $tournament->getCreatedAt())->format('Y-m-d'),
                'matchId' => (int) $match->getId(),
                'scoreFor' => $home ? $score1 : $score2,
                'scoreAgainst' => $home ? $score2 : $score1,
                'playoffRound' => $match->getPlayoffRound()?->value,
                'finished' => $tournament->getStatus() === TournamentStatus::FINISHED,
            ];
        }

        return $rows;
    }
}