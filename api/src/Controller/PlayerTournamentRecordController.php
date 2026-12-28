<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Tournament\Record\PlayerTournamentRecordService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;

final class PlayerTournamentRecordController extends AbstractController
{
    public function __construct(
        private PlayerTournamentRecordService $records,
        private SerializerInterface $serializer,
    ) {
    }

    #[Route('/api/players/{id}/tournament-record', name: 'api_players_tournament_record', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(int $id): JsonResponse
    {
        $viewer = $this->getUser();
        if (!$viewer instanceof User) {
            return new JsonResponse(['message' => 'Unauthorized'], 401);
        }
        $record = $this->records->recordFor($id, $viewer);
        if ($record === null) {
            return new JsonResponse(['message' => 'Not found'], 404);
        }

        return new JsonResponse($this->serializer->serialize($record, 'json'), 200, [], true);
    }
}
