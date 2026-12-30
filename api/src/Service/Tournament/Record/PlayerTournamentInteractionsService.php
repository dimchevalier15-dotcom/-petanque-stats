<?php

declare(strict_types=1);

namespace App\Service\Tournament\Record;

use App\Dto\Response\PlayerFrequentPartnerResponse;
use App\Dto\Response\PlayerInteractionBalanceResponse;
use App\Dto\Response\PlayerPartnerWinRateResponse;
use App\Dto\Response\PlayerTournamentEntryResponse;
use App\Dto\Response\PlayerTournamentInteractionsResponse;
use App\Dto\Response\PlayerTournamentMatchResponse;
use App\Dto\Response\TournamentTeamPlayerResponse;
use App\Entity\User;
use App\Enum\TournamentRegistration;

/**
 * Player-to-player figures of the record, computed only when the Joueurs tab is opened.
 */
final class PlayerTournamentInteractionsService
{
    private const OPPONENT_MIN_MATCHES = 2;
    private const PARTNER_MIN_MATCHES = 3;
    private const FREQUENT_PARTNER_LIMIT = 3;

    public function __construct(
        private PlayerTournamentRecordService $records,
    ) {
    }

    public function interactionsFor(
        int $playerId,
        User $viewer,
        PlayerTournamentInteractionsFilter $filter,
    ): ?PlayerTournamentInteractionsResponse {
        $record = $this->records->recordFor($playerId, $viewer);
        if ($record === null) {
            return null;
        }

        $entries = $this->counted($this->filtered($record->tournaments, $filter));

        return new PlayerTournamentInteractionsResponse(
            $this->nemesis($entries),
            $this->victim($entries),
            $this->bestPartner($entries, 2),
            $this->bestPartner($entries, 3),
            $this->bestPartner($entries, null),
            $this->frequentPartners($entries),
        );
    }

    /**
     * @param list<PlayerTournamentEntryResponse> $entries
     * @return list<PlayerTournamentEntryResponse>
     */
    private function filtered(array $entries, PlayerTournamentInteractionsFilter $filter): array
    {
        $allowed = array_map(
            static fn (TournamentRegistration $registration): string => $registration->value,
            $filter->registrations,
        );

        return array_values(array_filter(
            $entries,
            static function (PlayerTournamentEntryResponse $entry) use ($filter, $allowed): bool {
                $season = (int) substr($entry->date, 0, 4);

                return ($filter->season === null || $season === $filter->season)
                    && ($filter->teamSize === null || $entry->teamSize === $filter->teamSize)
                    && in_array($entry->registration, $allowed, true)
                    && ($filter->showRefused || $entry->participationCounted);
            },
        ));
    }

    /**
     * Super mêlée stays in the history but never feeds a figure.
     *
     * @param list<PlayerTournamentEntryResponse> $entries
     * @return list<PlayerTournamentEntryResponse>
     */
    private function counted(array $entries): array
    {
        return array_values(array_filter(
            $entries,
            static fn (PlayerTournamentEntryResponse $entry): bool => $entry->participationCounted
                && !($entry->teamSize === null && $entry->randomTeams),
        ));
    }

    /**
     * @param list<PlayerTournamentEntryResponse> $entries
     */
    private function nemesis(array $entries): ?PlayerInteractionBalanceResponse
    {
        return $this->pickOpponent($this->opponentBalances($entries), 'lost');
    }

    /**
     * @param list<PlayerTournamentEntryResponse> $entries
     */
    private function victim(array $entries): ?PlayerInteractionBalanceResponse
    {
        return $this->pickOpponent($this->opponentBalances($entries), 'won');
    }

    /**
     * @param list<PlayerTournamentEntryResponse> $entries
     * @return array<int, array{player: TournamentTeamPlayerResponse, won: int, lost: int}>
     */
    private function opponentBalances(array $entries): array
    {
        $balances = [];
        foreach ($entries as $entry) {
            foreach ($entry->matches as $match) {
                $this->tallyOpponents($balances, $match);
            }
        }

        return $balances;
    }

    /**
     * @param array<int, array{player: TournamentTeamPlayerResponse, won: int, lost: int}> $balances
     */
    private function tallyOpponents(array &$balances, PlayerTournamentMatchResponse $match): void
    {
        if ($match->scoreFor === $match->scoreAgainst) {
            return;
        }
        $won = $match->scoreFor > $match->scoreAgainst;
        foreach ($match->opponents as $opponent) {
            $row = $balances[$opponent->id] ?? ['player' => $opponent, 'won' => 0, 'lost' => 0];
            $row[$won ? 'won' : 'lost']++;
            $balances[$opponent->id] = $row;
        }
    }

    /**
     * @param array<int, array{player: TournamentTeamPlayerResponse, won: int, lost: int}> $balances
     */
    private function pickOpponent(array $balances, string $key): ?PlayerInteractionBalanceResponse
    {
        $best = null;
        foreach ($balances as $row) {
            if ($row['won'] + $row['lost'] < self::OPPONENT_MIN_MATCHES || $row[$key] < 1) {
                continue;
            }
            if ($best === null || $this->beatsOpponent($row, $best, $key)) {
                $best = $row;
            }
        }
        if ($best === null) {
            return null;
        }

        return new PlayerInteractionBalanceResponse($best['player'], $best['won'], $best['lost']);
    }

    /**
     * @param array{player: TournamentTeamPlayerResponse, won: int, lost: int} $candidate
     * @param array{player: TournamentTeamPlayerResponse, won: int, lost: int} $best
     */
    private function beatsOpponent(array $candidate, array $best, string $key): bool
    {
        $played = $candidate['won'] + $candidate['lost'];
        $bestPlayed = $best['won'] + $best['lost'];

        return [$candidate[$key], $played, $this->sortName($best['player']), $best['player']->id]
            > [$best[$key], $bestPlayed, $this->sortName($candidate['player']), $candidate['player']->id];
    }

    /**
     * @param list<PlayerTournamentEntryResponse> $entries
     */
    private function bestPartner(array $entries, ?int $teamSize): ?PlayerPartnerWinRateResponse
    {
        $best = null;
        foreach ($this->partnerMatchBalances($entries, $teamSize) as $row) {
            $played = $row['won'] + $row['lost'];
            if ($played < self::PARTNER_MIN_MATCHES) {
                continue;
            }
            $rate = (int) round(($row['won'] / $played) * 100);
            if ($best === null || $this->beatsPartner($row, $rate, $best)) {
                $best = [...$row, 'winRate' => $rate];
            }
        }
        if ($best === null) {
            return null;
        }

        return new PlayerPartnerWinRateResponse($best['player'], $best['won'], $best['lost'], $best['winRate']);
    }

    /**
     * @param list<PlayerTournamentEntryResponse> $entries
     * @return array<int, array{player: TournamentTeamPlayerResponse, won: int, lost: int}>
     */
    private function partnerMatchBalances(array $entries, ?int $teamSize): array
    {
        $balances = [];
        foreach ($entries as $entry) {
            if ($entry->randomTeams || ($teamSize !== null && $entry->teamSize !== $teamSize)) {
                continue;
            }
            foreach ($entry->matches as $match) {
                $this->tallyPartners($balances, $match);
            }
        }

        return $balances;
    }

    /**
     * @param array<int, array{player: TournamentTeamPlayerResponse, won: int, lost: int}> $balances
     */
    private function tallyPartners(array &$balances, PlayerTournamentMatchResponse $match): void
    {
        if ($match->scoreFor === $match->scoreAgainst) {
            return;
        }
        $won = $match->scoreFor > $match->scoreAgainst;
        foreach ($match->partners as $partner) {
            $row = $balances[$partner->id] ?? ['player' => $partner, 'won' => 0, 'lost' => 0];
            $row[$won ? 'won' : 'lost']++;
            $balances[$partner->id] = $row;
        }
    }

    /**
     * @param array{player: TournamentTeamPlayerResponse, won: int, lost: int} $candidate
     * @param array{player: TournamentTeamPlayerResponse, won: int, lost: int, winRate: int} $best
     */
    private function beatsPartner(array $candidate, int $rate, array $best): bool
    {
        $played = $candidate['won'] + $candidate['lost'];
        $bestPlayed = $best['won'] + $best['lost'];

        return [$rate, $played, $this->sortName($best['player']), $best['player']->id]
            > [$best['winRate'], $bestPlayed, $this->sortName($candidate['player']), $candidate['player']->id];
    }

    /**
     * Drawn teams say nothing about who someone chooses to play with.
     *
     * @param list<PlayerTournamentEntryResponse> $entries
     * @return list<PlayerFrequentPartnerResponse>
     */
    private function frequentPartners(array $entries): array
    {
        $groups = [];
        foreach ($entries as $entry) {
            if ($entry->randomTeams) {
                continue;
            }
            foreach ($entry->teammates as $teammate) {
                $groups[$teammate->id] ??= ['player' => $teammate, 'entries' => []];
                $groups[$teammate->id]['entries'][] = $entry;
            }
        }

        $partners = array_map($this->frequentPartner(...), array_values($groups));
        usort(
            $partners,
            static fn (PlayerFrequentPartnerResponse $left, PlayerFrequentPartnerResponse $right): int
                => [$right->tournaments, $right->won + $right->lost, $left->player->id]
                <=> [$left->tournaments, $left->won + $left->lost, $right->player->id],
        );

        return array_slice($partners, 0, self::FREQUENT_PARTNER_LIMIT);
    }

    /**
     * @param array{player: TournamentTeamPlayerResponse, entries: list<PlayerTournamentEntryResponse>} $group
     */
    private function frequentPartner(array $group): PlayerFrequentPartnerResponse
    {
        $won = 0;
        $lost = 0;
        $wins = 0;
        $podiums = 0;
        $quarters = 0;
        $roundsOf16 = 0;
        foreach ($group['entries'] as $entry) {
            foreach ($entry->matches as $match) {
                if ($match->scoreFor > $match->scoreAgainst) {
                    ++$won;
                } elseif ($match->scoreFor < $match->scoreAgainst) {
                    ++$lost;
                }
            }
            $level = $entry->result?->level;
            $wins += $level === 'winner' ? 1 : 0;
            $podiums += in_array($level, ['winner', 'runner_up', 'third'], true) ? 1 : 0;
            $quarters += $level === 'quarter' ? 1 : 0;
            $roundsOf16 += $level === 'round_of_16' ? 1 : 0;
        }

        return new PlayerFrequentPartnerResponse(
            $group['player'],
            count($group['entries']),
            $wins,
            $podiums,
            $quarters,
            $roundsOf16,
            $won,
            $lost,
        );
    }

    private function sortName(TournamentTeamPlayerResponse $player): string
    {
        $name = trim($player->firstName.' '.$player->lastName);

        return mb_strtolower($name !== '' ? $name : $player->nickname);
    }
}
