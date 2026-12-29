<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Dto\Request\UpdateTournamentMatchScoreRequest;
use App\Dto\Response\MatchTournamentLinkResponse;
use App\Dto\Response\TournamentStatsLinkResponse;
use App\Dto\Response\TournamentStatsPrefillResponse;
use App\Dto\Response\TournamentStatsSideResponse;
use App\Dto\Response\TournamentTeamPlayerResponse;
use App\Entity\Game;
use App\Entity\GameEnd;
use App\Entity\Player;
use App\Entity\Tournament;
use App\Entity\TournamentMatch;
use App\Entity\TournamentTeam;
use App\Entity\User;
use App\Enum\MatchNature;
use App\Enum\TournamentDayStatus;
use App\Enum\TournamentMatchPhase;
use App\Repository\TournamentMatchRepository;
use App\Repository\TournamentMeleeAssignmentRepository;
use App\Security\Voter\GameVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Links a tournament match (score only) with the match tracked ball by ball.
 * The tournament team 1 is always team A of the tracked match.
 */
final class TournamentStatsLinkService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TournamentContext $context,
        private TournamentScheduleService $schedule,
        private TournamentMatchRepository $matches,
        private TournamentMeleeAssignmentRepository $meleeAssignments,
        private AuthorizationCheckerInterface $authorization,
    ) {
    }

    /**
     * @return list<TournamentStatsLinkResponse>
     */
    public function links(User $user, int $tournamentId): array
    {
        $tournament = $this->context->requireMember($user, $tournamentId);
        $admin = $this->context->viewerIsAdmin($user, $tournament);
        /** @var list<Game> $games */
        $games = $this->entityManager->createQuery(
            'SELECT g FROM '.Game::class.' g JOIN g.tournamentMatch m WHERE m.tournament = :tournament',
        )->setParameter('tournament', $tournament)->getResult();

        return array_map(
            fn (Game $game): TournamentStatsLinkResponse => new TournamentStatsLinkResponse(
                (int) $game->getTournamentMatch()?->getId(),
                $this->authorization->isGranted(GameVoter::VIEW, $game) ? (int) $game->getId() : null,
                $admin || $this->isCreator($game, $user),
            ),
            $games,
        );
    }

    /** Everything needed to set up the tracked match, for someone allowed to enter its score. */
    public function prefill(User $user, int $tournamentId, int $matchId): TournamentStatsPrefillResponse
    {
        $tournament = $this->context->requireMember($user, $tournamentId);
        $match = $this->context->requireMatch($tournament, $matchId);
        $this->schedule->assertCanScore($user, $tournament, $match);
        if ($match->isFictional()) {
            throw new TournamentRuleException('match_not_ready', 'This match cannot be tracked.', 422);
        }
        if ($match->isFinished()) {
            throw new TournamentRuleException('match_finished', 'This match is already finished.');
        }
        if ($this->findGame($match) !== null) {
            throw new TournamentRuleException('match_already_tracked', 'This match already has statistics.');
        }
        [$sideA, $sideB] = $this->sides($tournament, $match);

        return new TournamentStatsPrefillResponse(
            (int) $tournament->getId(),
            (int) $match->getId(),
            $tournament->getName(),
            $match->getLaneNumber(),
            $sideA,
            $sideB,
            max(0, min(13, $match->getScore1() ?? 0)),
            max(0, min(13, $match->getScore2() ?? 0)),
        );
    }

    public function unlink(User $user, int $tournamentId, int $matchId): void
    {
        $tournament = $this->context->requireMember($user, $tournamentId);
        $game = $this->findGame($this->context->requireMatch($tournament, $matchId));
        if ($game === null) {
            return;
        }
        if (!$this->context->viewerIsAdmin($user, $tournament) && !$this->isCreator($game, $user)) {
            throw new TournamentAccessException();
        }
        $game->setTournamentMatch(null);
        $this->entityManager->flush();
    }

    public function tournamentOf(User $user, Game $game): ?MatchTournamentLinkResponse
    {
        $match = $game->getTournamentMatch();
        if ($match === null) {
            return null;
        }
        $tournament = $match->getTournament();

        return new MatchTournamentLinkResponse(
            (int) $tournament->getId(),
            (int) $match->getId(),
            $tournament->getName(),
            $this->context->isMember($user, $tournament),
        );
    }

    /**
     * Called while a tracked match is created, after it was played: a link that cannot be made
     * is dropped instead of losing the match.
     */
    public function attach(Game $game, ?int $tournamentMatchId, User $user): void
    {
        if ($tournamentMatchId === null) {
            return;
        }
        $match = $this->matches->find($tournamentMatchId);
        if (!$match instanceof TournamentMatch || $match->isFictional() || $this->findGame($match) !== null) {
            return;
        }
        if (!$this->takesPart($user, $match)) {
            return;
        }
        $game->setTournamentMatch($match);
        $game->setNature(MatchNature::COMPETITION);
        $game->setCompetitionName($match->getTournament()->getName());
    }

    /** Sends the final score to the tournament, without ever overwriting a validated one. */
    public function reportScore(Game $game): void
    {
        $match = $game->getTournamentMatch();
        $user = $game->getCreatedBy();
        if ($match === null || $user === null || $match->isFinished()) {
            return;
        }
        $score = ['A' => $game->getOpeningScoreA(), 'B' => $game->getOpeningScoreB()];
        foreach ($this->entityManager->getRepository(GameEnd::class)->findBy(['game' => $game]) as $end) {
            $score[$end->getWinner()] += $end->getPoints();
        }
        if (max($score) < $game->getTargetScore() || $score['A'] === $score['B']) {
            return;
        }
        $closed = $match->getDay()->getStatus() === TournamentDayStatus::CLOSED;
        if (!$this->takesPart($user, $match) || ($closed && !$this->context->viewerIsAdmin($user, $match->getTournament()))) {
            return;
        }
        $input = new UpdateTournamentMatchScoreRequest();
        $input->score1 = min(13, $score['A']);
        $input->score2 = min(13, $score['B']);
        try {
            $this->schedule->updateScore($user, (int) $match->getTournament()->getId(), (int) $match->getId(), $input);
        } catch (TournamentRuleException|TournamentAccessException|TournamentNotFoundException) {
            // The score stays to be entered by hand in the tournament.
        }
    }

    /** Administrators, and the players of the match. A super melee is scored by administrators only. */
    private function takesPart(User $user, TournamentMatch $match): bool
    {
        $tournament = $match->getTournament();
        if ($this->context->viewerIsAdmin($user, $tournament)) {
            return true;
        }
        $teamId = $this->context->viewerTeamId($user, $tournament);

        return $match->getPhase() !== TournamentMatchPhase::SUPER_MELEE
            && $teamId !== null
            && in_array($teamId, [$match->getTeam1()?->getId(), $match->getTeam2()?->getId()], true);
    }

    private function findGame(TournamentMatch $match): ?Game
    {
        return $this->entityManager->getRepository(Game::class)->findOneBy(['tournamentMatch' => $match]);
    }

    private function isCreator(Game $game, User $user): bool
    {
        return $game->getCreatedBy()?->getId() === $user->getId();
    }

    /**
     * @return array{TournamentStatsSideResponse, TournamentStatsSideResponse}
     */
    private function sides(Tournament $tournament, TournamentMatch $match): array
    {
        if ($match->getPhase() === TournamentMatchPhase::SUPER_MELEE) {
            $players = $this->meleeAssignments->playersByMatch($tournament)[(int) $match->getId()] ?? [];

            return [$this->side(null, $players[1] ?? []), $this->side(null, $players[2] ?? [])];
        }

        return [$this->teamSide($match->getTeam1()), $this->teamSide($match->getTeam2())];
    }

    private function teamSide(?TournamentTeam $team): TournamentStatsSideResponse
    {
        $players = [];
        foreach ($team?->getPlayers() ?? [] as $membership) {
            $players[] = $membership->getPlayer();
        }

        return $this->side($team?->getName(), $players);
    }

    /**
     * @param list<Player> $players
     */
    private function side(?string $name, array $players): TournamentStatsSideResponse
    {
        return new TournamentStatsSideResponse($name, array_map(
            static fn (Player $player): TournamentTeamPlayerResponse => new TournamentTeamPlayerResponse(
                (int) $player->getId(),
                $player->getFirstName(),
                $player->getLastName(),
                $player->getNickname(),
                null,
            ),
            $players,
        ));
    }
}
