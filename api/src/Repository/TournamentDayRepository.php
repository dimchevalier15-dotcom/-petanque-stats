<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Tournament;
use App\Entity\TournamentDay;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TournamentDay>
 */
final class TournamentDayRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TournamentDay::class);
    }

    public function findOneInTournament(Tournament $tournament, int $dayId): ?TournamentDay
    {
        return $this->findOneBy(['tournament' => $tournament, 'id' => $dayId]);
    }

    public function countForTournament(Tournament $tournament): int
    {
        return (int) $this->createQueryBuilder('day')
            ->select('COUNT(day.id)')
            ->andWhere('day.tournament = :tournament')
            ->setParameter('tournament', $tournament)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return list<TournamentDay>
     */
    public function findForTournament(Tournament $tournament): array
    {
        /** @var list<TournamentDay> $days */
        $days = $this->createQueryBuilder('day')
            ->innerJoin('day.stage', 'stage')
            ->addSelect('stage')
            ->andWhere('day.tournament = :tournament')
            ->setParameter('tournament', $tournament)
            ->orderBy('stage.position', 'ASC')
            ->addOrderBy('day.number', 'ASC')
            ->getQuery()
            ->getResult();

        return $days;
    }
}
