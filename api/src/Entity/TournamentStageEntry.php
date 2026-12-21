<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TournamentStageEntryRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TournamentStageEntryRepository::class)]
#[ORM\Table(name: 'tournament_stage_entries')]
#[ORM\UniqueConstraint(name: 'uniq_stage_entry_team', columns: ['stage_id', 'team_id'])]
class TournamentStageEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: TournamentStage::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private TournamentStage $stage;

    #[ORM\ManyToOne(targetEntity: TournamentTeam::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private TournamentTeam $team;

    #[ORM\Column(name: 'seed_rank', type: 'integer')]
    private int $seedRank;

    #[ORM\Column(name: 'group_number', type: 'integer')]
    private int $groupNumber;

    #[ORM\Column(name: 'tie_break_order', type: 'integer')]
    private int $tieBreakOrder;

    public function __construct(
        TournamentStage $stage,
        TournamentTeam $team,
        int $seedRank,
        int $groupNumber,
        int $tieBreakOrder,
    ) {
        $this->stage = $stage;
        $this->team = $team;
        $this->seedRank = $seedRank;
        $this->groupNumber = $groupNumber;
        $this->tieBreakOrder = $tieBreakOrder;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStage(): TournamentStage
    {
        return $this->stage;
    }

    public function getTeam(): TournamentTeam
    {
        return $this->team;
    }

    public function getSeedRank(): int
    {
        return $this->seedRank;
    }

    public function getGroupNumber(): int
    {
        return $this->groupNumber;
    }

    public function getTieBreakOrder(): int
    {
        return $this->tieBreakOrder;
    }
}
