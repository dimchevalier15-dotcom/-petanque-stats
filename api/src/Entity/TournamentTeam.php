<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TournamentTeamRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TournamentTeamRepository::class)]
#[ORM\Table(name: 'tournament_teams')]
class TournamentTeam
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tournament::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Tournament $tournament;

    #[ORM\Column(type: 'string', length: 120)]
    private string $name;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'seeding_weight', type: 'integer', nullable: true)]
    private ?int $seedingWeight = null;

    /**
     * @var Collection<int, TournamentTeamPlayer>
     */
    #[ORM\OneToMany(targetEntity: TournamentTeamPlayer::class, mappedBy: 'team')]
    private Collection $players;

    public function __construct(Tournament $tournament, string $name)
    {
        $this->tournament = $tournament;
        $this->name = $name;
        $this->createdAt = new DateTimeImmutable();
        $this->players = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTournament(): Tournament
    {
        return $this->tournament;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @param list<Player> $players
     */
    public function displayName(array $players): string
    {
        $custom = trim($this->name);
        if ($custom !== '') {
            return $custom;
        }
        $labels = [];
        foreach ($players as $player) {
            $label = self::defaultPlayerLabel($player);
            if ($label !== '') {
                $labels[] = $label;
            }
        }

        return implode(' / ', $labels);
    }

    public static function defaultPlayerLabel(Player $player): string
    {
        $lastName = trim($player->getLastName());
        $firstName = trim($player->getFirstName());
        if ($lastName !== '' && $firstName !== '') {
            $initial = mb_strtoupper(mb_substr($firstName, 0, 1, 'UTF-8'), 'UTF-8');

            return $lastName.' '.$initial.'.';
        }
        if ($lastName !== '') {
            return $lastName;
        }

        return $firstName;
    }

    public function rename(string $name): void
    {
        $this->name = $name;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getSeedingWeight(): ?int
    {
        return $this->seedingWeight;
    }

    public function setSeedingWeight(?int $seedingWeight): void
    {
        $this->seedingWeight = $seedingWeight;
    }

    /**
     * @return Collection<int, TournamentTeamPlayer>
     */
    public function getPlayers(): Collection
    {
        return $this->players;
    }
}
