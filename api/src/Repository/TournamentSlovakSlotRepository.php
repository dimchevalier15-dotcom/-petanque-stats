<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Tournament;
use App\Entity\TournamentSlovakSlot;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TournamentSlovakSlot>
 */
final class TournamentSlovakSlotRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TournamentSlovakSlot::class);
    }

    /**
     * @return list<TournamentSlovakSlot>
     */
    public function findForTournament(Tournament $tournament): array
    {
        /** @var list<TournamentSlovakSlot> $slots */
        $slots = $this->createQueryBuilder('slot')
            ->andWhere('slot.tournament = :tournament')
            ->setParameter('tournament', $tournament)
            ->orderBy('slot.groupNumber', 'ASC')
            ->addOrderBy('slot.seedRank', 'ASC')
            ->getQuery()
            ->getResult();

        return $slots;
    }
}
