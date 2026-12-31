<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\AdminTournamentService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;

final class AdminTournamentController extends AbstractController
{
    public function __construct(
        private AdminTournamentService $adminTournamentService,
        private SerializerInterface $serializer,
    ) {
    }

    #[Route('/api/admin/tournaments/search', name: 'api_admin_tournaments_search', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function search(Request $request): JsonResponse
    {
        $query = (string) $request->query->get('q', '');
        $items = $this->adminTournamentService->searchByName($query);
        $json = $this->serializer->serialize($items, 'json');

        return new JsonResponse($json, 200, [], true);
    }
}