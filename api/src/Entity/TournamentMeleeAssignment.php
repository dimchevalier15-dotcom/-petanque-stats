<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TournamentMeleeAssignmentRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TournamentMeleeAssignmentRepository::class)]
#[ORM\Table(name: 'tournament_melee_assignments')]
#[ORM\UniqueConstraint(name: 'uniq_melee_assignment_player', columns: ['match_id', 'player_id'])]
class TournamentMeleeAssignment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: TournamentMatch::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private TournamentMatch $match;

    #[ORM\ManyToOne(targetEntity: Player::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Player $player;

    #[ORM\Column(type: 'smallint')]
    private int $side;

    #[ORM\Column(type: 'smallint')]
    private int $position;

    public function __construct(TournamentMatch $match, Player $player, int $side, int $position)
    {
        $this->match = $match;
        $this->player = $player;
        $this->side = $side;
        $this->position = $position;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMatch(): TournamentMatch
    {
        return $this->match;
    }

    public function getPlayer(): Player
    {
        return $this->player;
    }

    public function getSide(): int
    {
        return $this->side;
    }

    public function getPosition(): int
    {
        return $this->position;
    }
}
