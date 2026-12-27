<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TournamentDayPhase;
use App\Enum\TournamentDayStatus;
use App\Enum\TournamentPlayoffRound;
use App\Repository\TournamentDayRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TournamentDayRepository::class)]
#[ORM\Table(name: 'tournament_days')]
#[ORM\UniqueConstraint(name: 'uniq_tournament_day_number', columns: ['stage_id', 'number'])]
class TournamentDay
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tournament::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Tournament $tournament;

    #[ORM\ManyToOne(targetEntity: TournamentStage::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private TournamentStage $stage;

    #[ORM\Column(type: 'integer')]
    private int $number;

    #[ORM\Column(type: 'string', length: 32, enumType: TournamentDayPhase::class)]
    private TournamentDayPhase $phase;

    #[ORM\Column(type: 'string', length: 20, enumType: TournamentDayStatus::class)]
    private TournamentDayStatus $status;

    #[ORM\Column(name: 'playoff_round', type: 'string', length: 20, nullable: true, enumType: TournamentPlayoffRound::class)]
    private ?TournamentPlayoffRound $playoffRound;

    /**
     * @var list<int>
     */
    #[ORM\Column(name: 'excluded_lane_numbers', type: 'json')]
    private array $excludedLaneNumbers;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'closed_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $closedAt = null;

    /**
     * @var list<int>|null
     */
    #[ORM\Column(name: 'bye_team_ids', type: 'json', nullable: true)]
    private ?array $byeTeamIds = null;

    /**
     * @var list<int>|null
     */
    #[ORM\Column(name: 'exempt_team_ids', type: 'json', nullable: true)]
    private ?array $exemptTeamIds = null;

    /**
     * @var list<int>|null
     */
    #[ORM\Column(name: 'draw_order', type: 'json', nullable: true)]
    private ?array $drawOrder = null;

    #[ORM\Column(name: 'bracket_key', type: 'string', length: 64, nullable: true)]
    private ?string $bracketKey = null;

    #[ORM\Column(name: 'rank_from', type: 'integer', nullable: true)]
    private ?int $rankFrom = null;

    #[ORM\Column(name: 'rank_to', type: 'integer', nullable: true)]
    private ?int $rankTo = null;

    /**
     * @param list<int> $excludedLaneNumbers
     */
    public function __construct(
        TournamentStage $stage,
        int $number,
        TournamentDayPhase $phase,
        array $excludedLaneNumbers,
        ?TournamentPlayoffRound $playoffRound = null,
    ) {
        $this->stage = $stage;
        $this->tournament = $stage->getTournament();
        $this->number = $number;
        $this->phase = $phase;
        $this->status = TournamentDayStatus::GENERATED;
        $this->playoffRound = $playoffRound;
        $this->excludedLaneNumbers = $excludedLaneNumbers;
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

    public function getStage(): TournamentStage
    {
        return $this->stage;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    public function getPhase(): TournamentDayPhase
    {
        return $this->phase;
    }

    public function getStatus(): TournamentDayStatus
    {
        return $this->status;
    }

    public function setStatus(TournamentDayStatus $status): void
    {
        $this->status = $status;
    }

    public function getPlayoffRound(): ?TournamentPlayoffRound
    {
        return $this->playoffRound;
    }

    /**
     * @return list<int>
     */
    public function getExcludedLaneNumbers(): array
    {
        $lanes = [];
        foreach ($this->excludedLaneNumbers as $lane) {
            $lanes[] = (int) $lane;
        }

        return $lanes;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getClosedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function close(DateTimeImmutable $closedAt): void
    {
        $this->status = TournamentDayStatus::CLOSED;
        $this->closedAt = $closedAt;
    }

    public function reopen(TournamentDayStatus $status): void
    {
        $this->status = $status;
        $this->closedAt = null;
    }

    /**
     * @param list<int> $byeTeamIds
     * @param list<int> $exemptTeamIds
     * @param list<int> $drawOrder
     */
    public function configureRound(
        array $byeTeamIds,
        array $exemptTeamIds,
        array $drawOrder,
        ?string $bracketKey,
        ?int $rankFrom,
        ?int $rankTo,
    ): void {
        $this->byeTeamIds = array_values($byeTeamIds);
        $this->exemptTeamIds = array_values($exemptTeamIds);
        $this->drawOrder = array_values($drawOrder);
        $this->bracketKey = $bracketKey;
        $this->rankFrom = $rankFrom;
        $this->rankTo = $rankTo;
    }

    /**
     * @param list<int> $byeTeamIds
     */
    public function replaceByeTeamIds(array $byeTeamIds): void
    {
        $this->byeTeamIds = array_values($byeTeamIds);
    }

    /**
     * @return list<int>
     */
    public function getByeTeamIds(): array
    {
        return self::integerList($this->byeTeamIds ?? []);
    }

    /**
     * @return list<int>
     */
    public function getExemptTeamIds(): array
    {
        return self::integerList($this->exemptTeamIds ?? []);
    }

    /**
     * @return list<int>
     */
    public function getDrawOrder(): array
    {
        return self::integerList($this->drawOrder ?? []);
    }

    public function getBracketKey(): ?string
    {
        return $this->bracketKey;
    }

    public function getRankFrom(): ?int
    {
        return $this->rankFrom;
    }

    public function getRankTo(): ?int
    {
        return $this->rankTo;
    }

    /**
     * @param list<int|string> $values
     * @return list<int>
     */
    private static function integerList(array $values): array
    {
        $numbers = [];
        foreach ($values as $value) {
            $numbers[] = (int) $value;
        }

        return $numbers;
    }
}
