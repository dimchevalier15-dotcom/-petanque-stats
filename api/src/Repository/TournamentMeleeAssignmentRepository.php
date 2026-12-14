<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Player;
use App\Entity\Tournament;
use App\Entity\TournamentMatch;
use App\Entity\TournamentMeleeAssignment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TournamentMeleeAssignment>
 */
final class TournamentMeleeAssignmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TournamentMeleeAssignment::class);
    }

    /**
     * @return list<TournamentMeleeAssignment>
     */
    public function findForTournament(Tournament $tournament): array
    {
        /** @var list<TournamentMeleeAssignment> $rows */
        $rows = $this->createQueryBuilder('assignment')
            ->innerJoin('assignment.match', 'match')
            ->addSelect('match')
            ->innerJoin('assignment.player', 'player')
            ->addSelect('player')
            ->andWhere('match.tournament = :tournament')
            ->setParameter('tournament', $tournament)
            ->orderBy('assignment.position', 'ASC')
            ->getQuery()
            ->getResult();

        return $rows;
    }

    public function playerHasAssignment(Tournament $tournament, Player $player): bool
    {
        $count = (int) $this->createQueryBuilder('assignment')
            ->select('COUNT(assignment.id)')
            ->innerJoin('assignment.match', 'match')
            ->andWhere('match.tournament = :tournament')
            ->andWhere('assignment.player = :player')
            ->setParameter('tournament', $tournament)
            ->setParameter('player', $player)
            ->getQuery()
            ->getSingleScalarResult();

        return $count > 0;
    }

    /**
     * Players of one match, grouped by side and ordered by draw position.
     *
     * @return array<int, list<Player>>
     */
    public function playersForMatch(TournamentMatch $match): array
    {
        /** @var list<TournamentMeleeAssignment> $rows */
        $rows = $this->createQueryBuilder('assignment')
            ->innerJoin('assignment.player', 'player')
            ->addSelect('player')
            ->andWhere('assignment.match = :match')
            ->setParameter('match', $match)
            ->orderBy('assignment.position', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->groupPlayers($rows);
    }

    /**
     * @return array<int, array<int, list<Player>>>
     */
    public function playersByMatch(Tournament $tournament): array
    {
        $grouped = [];
        foreach ($this->findForTournament($tournament) as $assignment) {
            $matchId = (int) $assignment->getMatch()->getId();
            $grouped[$matchId][$assignment->getSide()][] = $assignment->getPlayer();
        }

        return $grouped;
    }

    /**
     * @param list<TournamentMeleeAssignment> $rows
     * @return array<int, list<Player>>
     */
    private function groupPlayers(array $rows): array
    {
        $grouped = [];
        foreach ($rows as $assignment) {
            $grouped[$assignment->getSide()][] = $assignment->getPlayer();
        }

        return $grouped;
    }
}
