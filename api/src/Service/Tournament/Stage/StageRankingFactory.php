<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Dto\Response\TournamentRankingGroupResponse;
use App\Dto\Response\TournamentRankingResponse;
use App\Dto\Response\TournamentStandingResponse;
use App\Entity\TournamentStage;
use App\Entity\TournamentTeam;
use App\Repository\TournamentTeamPlayerRepository;

final class StageRankingFactory
{
    public function __construct(
        private TournamentTeamPlayerRepository $teamPlayers,
        private StageRoster $roster,
    ) {
    }

    /**
     * @param list<array{teamId: int, wins?: int, losses?: int, played?: int, pointsFor?: int, pointsAgainst?: int, buchholz?: ?int, fineBuchholz?: ?int, qualified?: bool}> $rows
     * @param list<array{number: int, rows: list<array{teamId: int, wins?: int, losses?: int, played?: int, pointsFor?: int, pointsAgainst?: int, buchholz?: ?int, fineBuchholz?: ?int, qualified?: bool}>}> $groups
     */
    public function build(TournamentStage $stage, array $rows, bool $tieUnresolved = false, array $groups = []): TournamentRankingResponse
    {
        $names = $this->names($stage);

        return new TournamentRankingResponse(
            $this->standings($rows, $names),
            $tieUnresolved,
            $this->groupResponses($groups, $names),
        );
    }

    /**
     * @param array<int, string> $names
     * @param list<array{teamId: int, wins?: int, losses?: int, played?: int, pointsFor?: int, pointsAgainst?: int, buchholz?: ?int, fineBuchholz?: ?int, qualified?: bool}> $rows
     * @return list<TournamentStandingResponse>
     */
    private function standings(array $rows, array $names): array
    {
        $standings = [];
        foreach ($rows as $index => $row) {
            $wins = $row['wins'] ?? 0;
            $losses = $row['losses'] ?? 0;
            $played = $row['played'] ?? ($wins + $losses);
            $pointsFor = $row['pointsFor'] ?? 0;
            $pointsAgainst = $row['pointsAgainst'] ?? 0;
            $standings[] = new TournamentStandingResponse(
                $index + 1,
                $row['teamId'],
                $names[$row['teamId']] ?? '',
                $played,
                $wins,
                0,
                $losses,
                $wins,
                $pointsFor,
                $pointsAgainst,
                $pointsFor - $pointsAgainst,
                false,
                $row['qualified'] ?? false,
                $row['buchholz'] ?? null,
                $row['fineBuchholz'] ?? null,
            );
        }

        return $standings;
    }

    /**
     * @param array<int, string> $names
     * @param list<array{number: int, rows: list<array{teamId: int, wins?: int, losses?: int, played?: int, pointsFor?: int, pointsAgainst?: int, buchholz?: ?int, fineBuchholz?: ?int, qualified?: bool}>}> $groups
     * @return list<TournamentRankingGroupResponse>
     */
    private function groupResponses(array $groups, array $names): array
    {
        $responses = [];
        foreach ($groups as $group) {
            $responses[] = new TournamentRankingGroupResponse(
                $group['number'],
                $this->standings($group['rows'], $names),
                false,
            );
        }

        return $responses;
    }

    /**
     * @return array<int, string>
     */
    private function names(TournamentStage $stage): array
    {
        $names = [];
        foreach ($this->roster->teams($stage) as $teamId => $team) {
            $names[$teamId] = $this->label($team);
        }

        return $names;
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
}
