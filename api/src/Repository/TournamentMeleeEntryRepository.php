<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Player;
use App\Entity\Tournament;
use App\Entity\TournamentMeleeEntry;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TournamentMeleeEntry>
 */
final class TournamentMeleeEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TournamentMeleeEntry::class);
    }

    /**
     * @return list<TournamentMeleeEntry>
     */
    public function findForTournament(Tournament $tournament): array
    {
        /** @var list<TournamentMeleeEntry> $entries */
        $entries = $this->createQueryBuilder('entry')
            ->innerJoin('entry.player', 'player')
            ->addSelect('player')
            ->andWhere('entry.tournament = :tournament')
            ->setParameter('tournament', $tournament)
            ->orderBy('entry.createdAt', 'ASC')
            ->addOrderBy('entry.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $entries;
    }

    /**
     * @return list<TournamentMeleeEntry>
     */
    public function findActiveForTournament(Tournament $tournament): array
    {
        return array_values(array_filter(
            $this->findForTournament($tournament),
            static fn (TournamentMeleeEntry $entry): bool => !$entry->isWithdrawn(),
        ));
    }

    public function findOneByTournamentAndPlayer(Tournament $tournament, Player $player): ?TournamentMeleeEntry
    {
        return $this->findOneBy(['tournament' => $tournament, 'player' => $player]);
    }

    /**
     * @param list<int> $tournamentIds
     * @return list<TournamentMeleeEntry>
     */
    public function findForPlayerInTournaments(Player $player, array $tournamentIds): array
    {
        if ($tournamentIds === []) {
            return [];
        }
        /** @var list<TournamentMeleeEntry> $entries */
        $entries = $this->createQueryBuilder('entry')
            ->innerJoin('entry.tournament', 'tournament')
            ->addSelect('tournament')
            ->andWhere('entry.player = :player')
            ->andWhere('tournament.id IN (:ids)')
            ->setParameter('player', $player)
            ->setParameter('ids', $tournamentIds)
            ->getQuery()
            ->getResult();

        return $entries;
    }

    public function userIsEntered(Tournament $tournament, User $user): bool
    {
        return (int) $this->createQueryBuilder('entry')
            ->select('COUNT(entry.id)')
            ->innerJoin('entry.player', 'player')
            ->andWhere('entry.tournament = :tournament')
            ->andWhere('player.user = :user')
            ->setParameter('tournament', $tournament)
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }
}
