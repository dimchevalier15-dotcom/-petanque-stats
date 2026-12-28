<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Dto\Request\CreateTournamentRequest;
use App\Dto\Request\UpdateTournamentRequest;
use App\Dto\Response\TournamentDetailResponse;
use App\Dto\Response\TournamentSummaryResponse;
use App\Dto\Response\TournamentUserSearchResponse;
use App\Entity\Country;
use App\Entity\Tournament;
use App\Entity\TournamentMember;
use App\Entity\TournamentStage;
use App\Entity\User;
use App\Enum\TournamentRegistration;
use App\Enum\TournamentSystem;
use App\Repository\CountryRepository;
use App\Repository\TournamentMemberRepository;
use App\Repository\TournamentRepository;
use App\Repository\UserRepository;
use App\Service\Tournament\Stage\StageCompatibility;
use App\Service\Tournament\Stage\StageSettings;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

final class TournamentCatalogService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TournamentRepository $tournaments,
        private TournamentMemberRepository $members,
        private UserRepository $users,
        private TournamentContext $context,
        private TournamentViewFactory $views,
        private TournamentLaneCatalog $lanes,
        private TournamentFormatPolicy $formats,
        private StageCompatibility $compatibility,
        private StageSettings $stageSettings,
        private CountryRepository $countries,
    ) {
    }

    /**
     * @return list<TournamentSummaryResponse>
     */
    public function listFor(User $user): array
    {
        $summaries = [];
        foreach ($this->tournaments->findForUser($user) as $tournament) {
            $summaries[] = $this->views->summary($tournament, $user);
        }

        return $summaries;
    }

    public function detail(User $user, int $tournamentId): TournamentDetailResponse
    {
        return $this->views->detail($user, $this->context->requireMember($user, $tournamentId));
    }

    public function publicDetail(string $publicUuid): TournamentDetailResponse
    {
        $tournament = $this->tournaments->findOneByPublicUuid($publicUuid);
        if (!$tournament instanceof Tournament) {
            throw new TournamentNotFoundException();
        }

        return $this->views->publicDetail($tournament);
    }

    public function create(User $user, CreateTournamentRequest $input): TournamentDetailResponse
    {
        $this->assertSettings($input->minPlayersPerTeam, $input->maxPlayersPerTeam, $input->startsAt, $input->endsAt);
        $this->formats->assertDrawsDisabled($input->drawsAllowed);
        $this->formats->assertNoDrawPoints($input->pointsForDraw);
        $parsed = $this->parseStages($input->stages);
        $minPlayers = $input->minPlayersPerTeam;
        $maxPlayers = $input->maxPlayersPerTeam;
        $first = $parsed[0]['system'];
        if ($first->usesIndividualRoster()) {
            $teamSize = (int) ($parsed[0]['settings']['teamSize'] ?? 2);
            $minPlayers = $teamSize;
            $maxPlayers = $teamSize;
        }
        $excluded = $this->lanes->normalizeExcluded($input->excludedLaneNumbers);
        $tournament = new Tournament(
            trim($input->name),
            $this->nullableText($input->description),
            $minPlayers,
            $maxPlayers,
            $input->pointsForWin,
            0,
            false,
            $input->numberOfLanes,
            $excluded,
            $this->date($input->startsAt),
            $this->date($input->endsAt),
            $user,
            $this->nullableText($input->rules),
        );
        $tournament->setRegistration(TournamentRegistration::from($input->registration));
        $tournament->setCountry($this->requireCountry($input->countryId));
        $this->entityManager->persist($tournament);
        foreach ($parsed as $index => $stage) {
            $this->entityManager->persist(new TournamentStage(
                $tournament,
                $index + 1,
                $stage['system'],
                $stage['settings'],
            ));
        }
        foreach ($this->uniqueIds($input->administratorUserIds) as $userId) {
            $administrator = $this->requireUser($userId);
            $this->entityManager->persist(new TournamentMember($tournament, $administrator, true));
        }
        $this->entityManager->flush();

        return $this->views->detail($user, $tournament);
    }

    public function update(User $user, int $tournamentId, UpdateTournamentRequest $input): TournamentDetailResponse
    {
        $tournament = $this->context->requireAdmin($user, $tournamentId);
        $this->assertSettings($input->minPlayersPerTeam, $input->maxPlayersPerTeam, $input->startsAt, $input->endsAt);
        $this->formats->assertDrawsDisabled($input->drawsAllowed);
        $tournament->updateSettings(
            trim($input->name),
            $this->nullableText($input->description),
            $input->minPlayersPerTeam,
            $input->maxPlayersPerTeam,
            $input->pointsForWin,
            $tournament->getPointsForDraw(),
            false,
            $input->numberOfLanes,
            $this->lanes->normalizeExcluded($input->excludedLaneNumbers),
            $this->date($input->startsAt),
            $this->date($input->endsAt),
            $this->nullableText($input->rules),
        );
        if ($input->registration !== null) {
            $tournament->setRegistration(TournamentRegistration::from($input->registration));
        }
        $this->entityManager->flush();

        return $this->views->detail($user, $tournament);
    }

    public function delete(User $user, int $tournamentId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($user, $tournamentId): void {
            $tournament = $this->context->requireAdmin($user, $tournamentId);
            $id = (int) $tournament->getId();
            $this->tournaments->lockById($id);
            $this->tournaments->deleteById($id);
        });
        $this->entityManager->clear();
    }

    /**
     * @return list<TournamentUserSearchResponse>
     */
    public function searchUsers(User $user, string $query): array
    {
        $prefix = trim($query);
        if (mb_strlen($prefix) < 2) {
            return [];
        }
        $results = [];
        foreach ($this->matchingAccounts($user, $prefix) as $found) {
            $results[] = new TournamentUserSearchResponse((int) $found->getId(), $found->getEmail());
        }

        return $results;
    }

    /**
     * @return list<User>
     */
    private function matchingAccounts(User $user, string $query): array
    {
        if ($user->canBrowseAccounts()) {
            return $this->users->searchByEmailPrefix($query);
        }
        $account = $this->users->findOneByEmail($query);

        return $account instanceof User ? [$account] : [];
    }

    /**
     * @param list<array{system?: string, settings?: array<string, mixed>}> $rawStages
     * @return list<array{system: TournamentSystem, settings: array<string, mixed>}>
     */
    private function parseStages(array $rawStages): array
    {
        $systems = [];
        foreach ($rawStages as $raw) {
            $system = TournamentSystem::tryFrom((string) ($raw['system'] ?? ''));
            if (!$system instanceof TournamentSystem) {
                throw new TournamentRuleException('invalid_format', 'The tournament system is unknown.', 422);
            }
            $systems[] = $system;
        }
        $this->compatibility->assertSequence($systems);
        $parsed = [];
        foreach ($systems as $index => $system) {
            $settings = $rawStages[$index]['settings'] ?? [];
            if (!is_array($settings)) {
                $settings = [];
            }
            $parsed[] = [
                'system' => $system,
                'settings' => $this->stageSettings->normalize($system, $settings, isset($systems[$index + 1])),
            ];
        }

        return $parsed;
    }

    private function assertSettings(int $minPlayers, int $maxPlayers, ?string $startsAt, ?string $endsAt): void
    {
        if ($maxPlayers < $minPlayers) {
            throw new TournamentRuleException('invalid_settings', 'The maximum number of players must be at least the minimum.', 422);
        }
        $start = $this->date($startsAt);
        $end = $this->date($endsAt);
        if ($start !== null && $end !== null && $end < $start) {
            throw new TournamentRuleException('invalid_settings', 'The end date must be on or after the start date.', 422);
        }
    }

    private function date(?string $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false) {
            throw new TournamentRuleException('invalid_settings', 'A date is invalid.', 422);
        }

        return $date;
    }

    private function nullableText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param list<int> $ids
     * @return list<int>
     */
    private function uniqueIds(array $ids): array
    {
        $unique = [];
        foreach ($ids as $id) {
            $unique[(int) $id] = (int) $id;
        }

        return array_values($unique);
    }

    private function requireUser(int $userId): User
    {
        $user = $this->users->find($userId);
        if (!$user instanceof User) {
            throw new TournamentRuleException('user_not_found', 'A selected user does not exist.', 422);
        }

        return $user;
    }

    private function requireCountry(int $countryId): Country
    {
        $country = $this->countries->find($countryId);
        if (!$country instanceof Country) {
            throw new TournamentRuleException('country_not_found', 'The selected country does not exist.', 422);
        }

        return $country;
    }
}
