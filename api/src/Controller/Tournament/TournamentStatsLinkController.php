<?php

declare(strict_types=1);

namespace App\Controller\Tournament;

use App\Entity\Game;
use App\Security\Voter\GameVoter;
use App\Service\Tournament\TournamentStatsLinkService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class TournamentStatsLinkController extends AbstractController
{
    public function __construct(
        private TournamentHttp $http,
        private TournamentStatsLinkService $links,
    ) {
    }

    #[Route('/api/tournaments/{tournamentId}/stats-links', name: 'api_tournaments_stats_links', methods: ['GET'], requirements: ['tournamentId' => '\d+'])]
    public function links(int $tournamentId): Response
    {
        return $this->http->respond(fn () => $this->links->links($this->http->user($this->getUser()), $tournamentId));
    }

    #[Route('/api/tournaments/{tournamentId}/matches/{matchId}/stats-prefill', name: 'api_tournaments_stats_prefill', methods: ['GET'], requirements: ['tournamentId' => '\d+', 'matchId' => '\d+'])]
    public function prefill(int $tournamentId, int $matchId): Response
    {
        return $this->http->respond(
            fn () => $this->links->prefill($this->http->user($this->getUser()), $tournamentId, $matchId),
        );
    }

    #[Route('/api/tournaments/{tournamentId}/matches/{matchId}/stats-link', name: 'api_tournaments_stats_unlink', methods: ['DELETE'], requirements: ['tournamentId' => '\d+', 'matchId' => '\d+'])]
    public function unlink(int $tournamentId, int $matchId): Response
    {
        return $this->http->respond(
            fn () => $this->links->unlink($this->http->user($this->getUser()), $tournamentId, $matchId),
            204,
        );
    }

    #[Route('/api/matches/{id}/tournament-link', name: 'api_matches_tournament_link', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted(GameVoter::VIEW, subject: 'game')]
    public function tournamentOf(#[MapEntity] Game $game): Response
    {
        return $this->http->respond(
            fn () => ['link' => $this->links->tournamentOf($this->http->user($this->getUser()), $game)],
        );
    }
}
