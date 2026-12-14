<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Tournament;
use App\Entity\TournamentMeleeEntry;
use App\Entity\TournamentMember;
use App\Entity\TournamentTeamPlayer;
use App\Entity\User;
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

    public function findOneByPublicUuid(string $publicUuid): ?Tournament
    {
        return $this->findOneBy(['publicUuid' => $publicUuid]);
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
        $connection->executeStatement('DELETE FROM tournament_championship_pairings WHERE tournament_id = ?', [$id]);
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
        $connection->executeStatement('DELETE FROM tournament_slovak_slots WHERE tournament_id = ?', [$id]);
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
