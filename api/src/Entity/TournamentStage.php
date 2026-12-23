<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TournamentStageStatus;
use App\Enum\TournamentSystem;
use App\Repository\TournamentStageRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TournamentStageRepository::class)]
#[ORM\Table(name: 'tournament_stages')]
#[ORM\UniqueConstraint(name: 'uniq_tournament_stage_position', columns: ['tournament_id', 'position'])]
class TournamentStage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tournament::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Tournament $tournament;

    #[ORM\Column(type: 'smallint')]
    private int $position;

    #[ORM\Column(name: 'system_name', type: 'string', length: 32, enumType: TournamentSystem::class)]
    private TournamentSystem $system;

    #[ORM\Column(type: 'string', length: 20, enumType: TournamentStageStatus::class)]
    private TournamentStageStatus $status;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(type: 'json')]
    private array $settings;

    /**
     * @param array<string, mixed> $settings
     */
    public function __construct(Tournament $tournament, int $position, TournamentSystem $system, array $settings)
    {
        $this->tournament = $tournament;
        $this->position = $position;
        $this->system = $system;
        $this->status = TournamentStageStatus::PENDING;
        $this->settings = $settings;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTournament(): Tournament
    {
        return $this->tournament;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getSystem(): TournamentSystem
    {
        return $this->system;
    }

    public function getStatus(): TournamentStageStatus
    {
        return $this->status;
    }

    public function setStatus(TournamentStageStatus $status): void
    {
        $this->status = $status;
    }

    /**
     * @return array<string, mixed>
     */
    public function getSettings(): array
    {
        return $this->settings;
    }

    public function intSetting(string $key, int $default = 0): int
    {
        $value = $this->settings[$key] ?? $default;

        return is_numeric($value) ? (int) $value : $default;
    }

    public function boolSetting(string $key, bool $default = false): bool
    {
        $value = $this->settings[$key] ?? $default;

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function stringSetting(string $key, string $default = ''): string
    {
        $value = $this->settings[$key] ?? $default;

        return is_string($value) ? $value : $default;
    }
}
