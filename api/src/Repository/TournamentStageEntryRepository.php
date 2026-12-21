<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\TournamentStage;
use App\Entity\TournamentStageEntry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TournamentStageEntry>
 */
final class TournamentStageEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TournamentStageEntry::class);
    }

    /**
     * @return list<TournamentStageEntry>
     */
    public function findForStage(TournamentStage $stage): array
    {
        /** @var list<TournamentStageEntry> $entries */
        $entries = $this->createQueryBuilder('entry')
            ->andWhere('entry.stage = :stage')
            ->setParameter('stage', $stage)
            ->orderBy('entry.groupNumber', 'ASC')
            ->addOrderBy('entry.seedRank', 'ASC')
            ->getQuery()
            ->getResult();

        return $entries;
    }
}
