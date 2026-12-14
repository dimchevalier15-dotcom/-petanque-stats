<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Dto\Request\CreateTournamentRequest;
use App\Dto\Request\UpdateTournamentRequest;
use App\Dto\Response\TournamentDetailResponse;
use App\Dto\Response\TournamentSummaryResponse;
use App\Dto\Response\TournamentUserSearchResponse;
use App\Entity\Tournament;
use App\Entity\TournamentMember;
use App\Entity\User;
use App\Enum\TournamentFormat;
use App\Repository\TournamentDayRepository;
use App\Repository\TournamentMemberRepository;
use App\Repository\TournamentRepository;
use App\Repository\UserRepository;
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
        private TournamentDayRepository $days,
    ) {
    }

    /**
     * @return list<TournamentSummaryResponse>
     */
    public function listFor(User $user): array
    {
        $summaries = [];
        foreach ($this->tournaments->findForUser($user) as $tournament) {
            $summaries[] = $this->views->summary($tournament);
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
        if (!$user->canCreateTournaments()) {
            throw new TournamentAccessException();
        }
        $this->assertSettings($input->minPlayersPerTeam, $input->maxPlayersPerTeam, $input->startsAt, $input->endsAt);
        $format = $this->format($input->format);
        $this->formats->assertDrawsDisabled($input->drawsAllowed);
        $this->formats->assertNoDrawPoints($input->pointsForDraw);
        $minPlayers = $input->minPlayersPerTeam;
        $maxPlayers = $input->maxPlayersPerTeam;
        $meleeRounds = null;
        if ($format === TournamentFormat::SUPER_MELEE) {
            $minPlayers = $this->formats->meleeTeamSize($minPlayers, $maxPlayers);
            $maxPlayers = $minPlayers;
            $meleeRounds = $this->formats->meleeRounds($input->meleeRounds);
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
            $format,
            $this->formats->swissRounds($format, $input->swissRounds),
            $this->formats->playoffQualifiers($format, $input->playoffQualifiers),
            $this->nullableText($input->rules),
        );
        if ($meleeRounds !== null) {
            $tournament->configureMelee($meleeRounds);
        }
        if ($format === TournamentFormat::SLOVAK_MASTERS) {
            $slovak = $this->slovakSettings(
                $input->slovakGroupCount,
                $input->slovakTeamsPerGroup,
                $input->slovakQualifiersPerGroup,
                $input->slovakDistribution,
            );
            $tournament->configureSlovak(
                $slovak->groupCount,
                $slovak->teamsPerGroup,
                $slovak->qualifiersPerGroup,
                $slovak->distribution,
            );
        }
        $this->entityManager->persist($tournament);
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
        if ($tournament->getFormat() === TournamentFormat::SUPER_MELEE) {
            $input->minPlayersPerTeam = $tournament->getMinPlayersPerTeam();
            $input->maxPlayersPerTeam = $tournament->getMaxPlayersPerTeam();
        }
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
        $this->updateSlovakSettings($tournament, $input);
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
        if (!$user->canCreateTournaments() && !$this->members->userIsAdminSomewhere($user)) {
            throw new TournamentAccessException();
        }
        $prefix = trim($query);
        if (mb_strlen($prefix) < 2) {
            return [];
        }
        $results = [];
        foreach ($this->users->searchByEmailPrefix($prefix) as $found) {
            $results[] = new TournamentUserSearchResponse((int) $found->getId(), $found->getEmail());
        }

        return $results;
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

    private function updateSlovakSettings(Tournament $tournament, UpdateTournamentRequest $input): void
    {
        if ($tournament->getFormat() !== TournamentFormat::SLOVAK_MASTERS || $input->slovakGroupCount === null) {
            return;
        }
        $slovak = $this->slovakSettings(
            $input->slovakGroupCount,
            $input->slovakTeamsPerGroup,
            $input->slovakQualifiersPerGroup,
            $input->slovakDistribution,
        );
        $unchanged = $tournament->getSlovakGroupCount() === $slovak->groupCount
            && $tournament->getSlovakTeamsPerGroup() === $slovak->teamsPerGroup
            && $tournament->getSlovakQualifiersPerGroup() === $slovak->qualifiersPerGroup
            && $tournament->getSlovakDistribution() === $slovak->distribution->value;
        if ($this->days->countForTournament($tournament) > 0 && !$unchanged) {
            throw new TournamentRuleException('slovak_groups_locked', 'The group settings are fixed once the first round is generated.', 409);
        }
        if ($unchanged) {
            return;
        }
        $tournament->configureSlovak(
            $slovak->groupCount,
            $slovak->teamsPerGroup,
            $slovak->qualifiersPerGroup,
            $slovak->distribution,
        );
    }

    private function slovakSettings(?int $groupCount, ?int $teamsPerGroup, ?int $qualifiers, ?string $distribution): SlovakMastersSettings
    {
        return SlovakMastersSettings::parse($groupCount ?? 0, $teamsPerGroup ?? 0, $qualifiers ?? 0, $distribution ?? '');
    }

    private function format(string $value): TournamentFormat
    {
        $format = TournamentFormat::tryFrom($value);
        if (!$format instanceof TournamentFormat) {
            throw new TournamentRuleException('invalid_format', 'The tournament format is unknown.', 422);
        }

        return $format;
    }

    private function requireUser(int $userId): User
    {
        $user = $this->users->find($userId);
        if (!$user instanceof User) {
            throw new TournamentRuleException('user_not_found', 'A selected user does not exist.', 422);
        }

        return $user;
    }
}
