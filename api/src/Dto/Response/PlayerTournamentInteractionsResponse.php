<?php

declare(strict_types=1);

namespace App\Dto\Response;

final class PlayerTournamentInteractionsResponse
{
    /**
     * @param list<PlayerFrequentPartnerResponse> $frequentPartners
     */
    public function __construct(
        public ?PlayerInteractionBalanceResponse $nemesis,
        public ?PlayerInteractionBalanceResponse $victim,
        public ?PlayerPartnerWinRateResponse $bestDoublette,
        public ?PlayerPartnerWinRateResponse $bestTriplette,
        public ?PlayerPartnerWinRateResponse $bestWinRate,
        public array $frequentPartners,
    ) {
    }
}
