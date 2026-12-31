<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Player;
use App\Entity\Tournament;
use App\Entity\TournamentMeleeEntry;
use App\Entity\TournamentMember;
use App\Entity\TournamentTeamPlayer;
use App\Entity\User;
use App\Enum\TournamentStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Tournament>
 */
final class TournamentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Tournament::class);
    }

    /**
     * Tournaments already started where the player is in a team or in the mêlée roster.
     *
     * @return list<Tournament>
     */
    public function findStartedForPlayer(Player $player): array
    {
        return $this->findForPlayer($player, true);
    }

    /**
     * Tournaments where the player is in a team or in the mêlée roster.
     *
     * @return list<Tournament>
     */
    public function findForPlayer(Player $player, bool $startedOnly = false): array
    {
        $query = $this->createQueryBuilder('t')
            ->leftJoin(TournamentTeamPlayer::class, 'roster', 'WITH', 'roster.tournament = t AND roster.player = :player')
            ->leftJoin(TournamentMeleeEntry::class, 'melee', 'WITH', 'melee.tournament = t AND melee.player = :player')
            ->andWhere('roster.id IS NOT NULL OR melee.id IS NOT NULL')
            ->setParameter('player', $player)
            ->distinct();
        if ($startedOnly) {
            $query->andWhere('t.status != :upcoming')->setParameter('upcoming', TournamentStatus::UPCOMING);
        }
        /** @var list<Tournament> $tournaments */
        $tournaments = $query->getQuery()->getResult();

        return $tournaments;
    }

    public function findOneByPublicUuid(string $publicUuid): ?Tournament
    {
        return $this->findOneBy(['publicUuid' => $publicUuid]);
    }

    /**
     * @return list<Tournament>
     */
    public function searchByNamePrefix(string $prefix, int $limit = 8): array
    {
        /** @var list<Tournament> $tournaments */
        $tournaments = $this->createQueryBuilder('t')
            ->andWhere('LOWER(t.name) LIKE :prefix')
            ->setParameter('prefix', mb_strtolower($prefix).'%')
            ->orderBy('t.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $tournaments;
    }

    public function lockById(int $id): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            'SELECT id FROM tournaments WHERE id = ? FOR UPDATE',
            [$id],
        );
    }

    public function deleteById(int $id): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE tournament_matches SET home_source_match_id = NULL, away_source_match_id = NULL WHERE tournament_id = ?',
            [$id],
        );
        $connection->executeStatement(
            'DELETE assignment FROM tournament_melee_assignments assignment INNER JOIN tournament_matches match_row ON match_row.id = assignment.match_id WHERE match_row.tournament_id = ?',
            [$id],
        );
        $connection->executeStatement(
            'DELETE slot FROM tournament_day_team_slots slot INNER JOIN tournament_days day ON day.id = slot.day_id WHERE day.tournament_id = ?',
            [$id],
        );
        $connection->executeStatement('DELETE FROM tournament_matches WHERE tournament_id = ?', [$id]);
        $connection->executeStatement(
            'DELETE fake FROM tournament_day_fake_teams fake INNER JOIN tournament_days day ON day.id = fake.day_id WHERE day.tournament_id = ?',
            [$id],
        );
        $connection->executeStatement('DELETE FROM tournament_days WHERE tournament_id = ?', [$id]);
        $connection->executeStatement(
            'DELETE entry FROM tournament_stage_entries entry INNER JOIN tournament_stages stage ON stage.id = entry.stage_id WHERE stage.tournament_id = ?',
            [$id],
        );
        $connection->executeStatement('DELETE FROM tournament_stages WHERE tournament_id = ?', [$id]);
        $connection->executeStatement('DELETE FROM tournament_melee_entries WHERE tournament_id = ?', [$id]);
        $connection->executeStatement('DELETE FROM tournament_team_players WHERE tournament_id = ?', [$id]);
        $connection->executeStatement('DELETE FROM tournament_teams WHERE tournament_id = ?', [$id]);
        $connection->executeStatement('DELETE FROM tournament_members WHERE tournament_id = ?', [$id]);
        $connection->executeStatement('DELETE FROM tournaments WHERE id = ?', [$id]);
    }

    /**
     * @return list<Tournament>
     */
    public function findForUser(User $user): array
    {
        /** @var list<Tournament> $tournaments */
        $tournaments = $this->createQueryBuilder('t')
            ->leftJoin(TournamentMember::class, 'membership', 'WITH', 'membership.tournament = t AND membership.user = :user AND membership.admin = true')
            ->leftJoin(TournamentTeamPlayer::class, 'roster', 'WITH', 'roster.tournament = t')
            ->leftJoin('roster.player', 'player', 'WITH', 'player.user = :user')
            ->leftJoin(TournamentMeleeEntry::class, 'melee', 'WITH', 'melee.tournament = t')
            ->leftJoin('melee.player', 'meleePlayer', 'WITH', 'meleePlayer.user = :user')
            ->andWhere('membership.id IS NOT NULL OR player.id IS NOT NULL OR meleePlayer.id IS NOT NULL')
            ->setParameter('user', $user)
            ->distinct()
            ->orderBy('t.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return $tournaments;
    }
}
