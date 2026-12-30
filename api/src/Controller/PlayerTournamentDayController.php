<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Tournament\PlayerTournamentDayService;
use App\Service\Tournament\TournamentNotFoundException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;

final class PlayerTournamentDayController extends AbstractController
{
    public function __construct(
        private PlayerTournamentDayService $days,
        private SerializerInterface $serializer,
    ) {
    }

    #[Route('/api/me/tournament-days', name: 'api_me_tournament_days', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $viewer = $this->getUser();
        if (!$viewer instanceof User) {
            return new JsonResponse(['message' => 'Unauthorized'], 401);
        }

        return new JsonResponse($this->serializer->serialize($this->days->todayFor($viewer), 'json'), 200, [], true);
    }

    #[Route('/api/tournaments/{id}/player-day', name: 'api_tournaments_player_day', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(int $id): JsonResponse
    {
        $viewer = $this->getUser();
        if (!$viewer instanceof User) {
            return new JsonResponse(['message' => 'Unauthorized'], 401);
        }
        try {
            $day = $this->days->dayFor($viewer, $id);
        } catch (TournamentNotFoundException) {
            $day = null;
        }
        if ($day === null) {
            return new JsonResponse(['error' => 'not_found', 'message' => 'Tournament not found.'], 404);
        }

        return new JsonResponse($this->serializer->serialize($day, 'json'), 200, [], true);
    }
}
