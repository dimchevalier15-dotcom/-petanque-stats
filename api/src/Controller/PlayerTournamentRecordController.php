<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\TournamentRegistration;
use App\Service\Tournament\Record\PlayerTournamentHighlightsService;
use App\Service\Tournament\Record\PlayerTournamentInteractionsFilter;
use App\Service\Tournament\Record\PlayerTournamentInteractionsService;
use App\Service\Tournament\Record\PlayerTournamentRecordService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;

final class PlayerTournamentRecordController extends AbstractController
{
    public function __construct(
        private PlayerTournamentRecordService $records,
        private PlayerTournamentInteractionsService $interactions,
        private PlayerTournamentHighlightsService $highlights,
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

    #[Route('/api/players/{id}/tournament-record/highlights', name: 'api_players_tournament_record_highlights', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function highlights(int $id, Request $request): JsonResponse
    {
        $viewer = $this->getUser();
        if (!$viewer instanceof User) {
            return new JsonResponse(['message' => 'Unauthorized'], 401);
        }
        $filter = $this->interactionsFilter($request);
        if ($filter === null) {
            return new JsonResponse(['message' => 'Invalid filter'], 422);
        }
        $highlights = $this->highlights->highlightsFor($id, $viewer, $filter);
        if ($highlights === null) {
            return new JsonResponse(['message' => 'Not found'], 404);
        }

        return new JsonResponse($this->serializer->serialize($highlights, 'json'), 200, [], true);
    }

    #[Route('/api/players/{id}/tournament-record/players', name: 'api_players_tournament_record_players', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function players(int $id, Request $request): JsonResponse
    {
        $viewer = $this->getUser();
        if (!$viewer instanceof User) {
            return new JsonResponse(['message' => 'Unauthorized'], 401);
        }
        $filter = $this->interactionsFilter($request);
        if ($filter === null) {
            return new JsonResponse(['message' => 'Invalid filter'], 422);
        }
        $interactions = $this->interactions->interactionsFor($id, $viewer, $filter);
        if ($interactions === null) {
            return new JsonResponse(['message' => 'Not found'], 404);
        }

        return new JsonResponse($this->serializer->serialize($interactions, 'json'), 200, [], true);
    }

    private function interactionsFilter(Request $request): ?PlayerTournamentInteractionsFilter
    {
        $registrations = $this->registrations($request->query->get('registrations'));
        if ($registrations === null) {
            return null;
        }
        $season = $this->optionalPositiveInt($request->query->get('season'));
        $teamSize = $this->optionalPositiveInt($request->query->get('teamSize'));
        if ($season === false || $teamSize === false) {
            return null;
        }

        return new PlayerTournamentInteractionsFilter(
            $season,
            $teamSize,
            $registrations,
            $request->query->getBoolean('showRefused'),
        );
    }

    /**
     * @return list<TournamentRegistration>|null
     */
    private function registrations(mixed $raw): ?array
    {
        if ($raw === null) {
            return [TournamentRegistration::OFFICIAL, TournamentRegistration::UNOFFICIAL];
        }
        if ($raw === '') {
            return [];
        }
        if (!is_string($raw)) {
            return null;
        }
        $registrations = [];
        foreach (explode(',', $raw) as $value) {
            $registration = TournamentRegistration::tryFrom(trim($value));
            if ($registration === null) {
                return null;
            }
            $registrations[] = $registration;
        }

        return $registrations;
    }

    private function optionalPositiveInt(mixed $raw): int|false|null
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (!is_string($raw) && !is_int($raw)) {
            return false;
        }
        if (!ctype_digit((string) $raw) || (int) $raw < 1) {
            return false;
        }

        return (int) $raw;
    }
}
