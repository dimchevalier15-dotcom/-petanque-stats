<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TournamentSlovakSlotRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TournamentSlovakSlotRepository::class)]
#[ORM\Table(name: 'tournament_slovak_slots')]
#[ORM\UniqueConstraint(name: 'uniq_slovak_slot_team', columns: ['tournament_id', 'team_id'])]
class TournamentSlovakSlot
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tournament::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Tournament $tournament;

    #[ORM\ManyToOne(targetEntity: TournamentTeam::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private TournamentTeam $team;

    #[ORM\Column(name: 'group_number', type: 'integer')]
    private int $groupNumber;

    #[ORM\Column(name: 'seed_rank', type: 'integer')]
    private int $seedRank;

    #[ORM\Column(name: 'tie_break_order', type: 'integer')]
    private int $tieBreakOrder;

    public function __construct(
        Tournament $tournament,
        TournamentTeam $team,
        int $groupNumber,
        int $seedRank,
        int $tieBreakOrder,
    ) {
        $this->tournament = $tournament;
        $this->team = $team;
        $this->groupNumber = $groupNumber;
        $this->seedRank = $seedRank;
        $this->tieBreakOrder = $tieBreakOrder;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTournament(): Tournament
    {
        return $this->tournament;
    }

    public function getTeam(): TournamentTeam
    {
        return $this->team;
    }

    public function getGroupNumber(): int
    {
        return $this->groupNumber;
    }

    public function getSeedRank(): int
    {
        return $this->seedRank;
    }

    public function getTieBreakOrder(): int
    {
        return $this->tieBreakOrder;
    }
}
