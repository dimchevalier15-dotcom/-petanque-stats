<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Tournament;
use App\Entity\TournamentStage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TournamentStage>
 */
final class TournamentStageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TournamentStage::class);
    }

    /**
     * @return list<TournamentStage>
     */
    public function findForTournament(Tournament $tournament): array
    {
        /** @var list<TournamentStage> $stages */
        $stages = $this->createQueryBuilder('stage')
            ->andWhere('stage.tournament = :tournament')
            ->setParameter('tournament', $tournament)
            ->orderBy('stage.position', 'ASC')
            ->getQuery()
            ->getResult();

        return $stages;
    }

    public function first(Tournament $tournament): ?TournamentStage
    {
        return $this->findOneBy(['tournament' => $tournament, 'position' => 1]);
    }
}
