<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TournamentMeleeEntryRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TournamentMeleeEntryRepository::class)]
#[ORM\Table(name: 'tournament_melee_entries')]
#[ORM\UniqueConstraint(name: 'uniq_melee_entry', columns: ['tournament_id', 'player_id'])]
class TournamentMeleeEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tournament::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Tournament $tournament;

    #[ORM\ManyToOne(targetEntity: Player::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Player $player;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column]
    private bool $withdrawn = false;

    /** False when the linked player says they did not play: the tournament leaves their record. */
    #[ORM\Column(options: ['default' => true])]
    private bool $counted = true;

    public function __construct(Tournament $tournament, Player $player)
    {
        $this->tournament = $tournament;
        $this->player = $player;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTournament(): Tournament
    {
        return $this->tournament;
    }

    public function getPlayer(): Player
    {
        return $this->player;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isWithdrawn(): bool
    {
        return $this->withdrawn;
    }

    public function withdraw(): void
    {
        $this->withdrawn = true;
    }

    public function restore(): void
    {
        $this->withdrawn = false;
    }

    public function isCounted(): bool
    {
        return $this->counted;
    }

    public function setCounted(bool $counted): void
    {
        $this->counted = $counted;
    }
}
