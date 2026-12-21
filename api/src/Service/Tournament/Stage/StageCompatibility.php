<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Enum\TournamentSystem;
use App\Service\Tournament\TournamentRuleException;

final class StageCompatibility
{
    /**
     * @return list<TournamentSystem>
     */
    public function followers(?TournamentSystem $current): array
    {
        if ($current === null) {
            return TournamentSystem::cases();
        }

        return match ($current) {
            TournamentSystem::MELEE => [
                TournamentSystem::ROUND_ROBIN,
                TournamentSystem::SWISS,
                TournamentSystem::DOUBLE_ELIM_POOLS,
                TournamentSystem::KNOCKOUT,
                TournamentSystem::DOUBLE_ELIMINATION,
                TournamentSystem::ABCD,
            ],
            TournamentSystem::ROUND_ROBIN => [
                TournamentSystem::SWISS,
                TournamentSystem::DOUBLE_ELIM_POOLS,
                TournamentSystem::KNOCKOUT,
                TournamentSystem::DOUBLE_ELIMINATION,
                TournamentSystem::ABCD,
            ],
            TournamentSystem::SWISS => [
                TournamentSystem::ROUND_ROBIN,
                TournamentSystem::DOUBLE_ELIM_POOLS,
                TournamentSystem::KNOCKOUT,
                TournamentSystem::DOUBLE_ELIMINATION,
                TournamentSystem::ABCD,
            ],
            TournamentSystem::DOUBLE_ELIM_POOLS => [
                TournamentSystem::ROUND_ROBIN,
                TournamentSystem::SWISS,
                TournamentSystem::KNOCKOUT,
                TournamentSystem::DOUBLE_ELIMINATION,
                TournamentSystem::ABCD,
            ],
            TournamentSystem::KNOCKOUT,
            TournamentSystem::DOUBLE_ELIMINATION,
            TournamentSystem::ABCD,
            TournamentSystem::SUPER_MELEE => [],
        };
    }

    /**
     * @param list<TournamentSystem> $systems
     */
    public function assertSequence(array $systems): void
    {
        if ($systems === []) {
            throw new TournamentRuleException('invalid_stages', 'A tournament needs at least one stage.', 422);
        }
        if (count($systems) > 3) {
            throw new TournamentRuleException('invalid_stages', 'A tournament can have at most three stages.', 422);
        }
        $first = $systems[0];
        if ($first === TournamentSystem::MELEE && count($systems) < 2) {
            throw new TournamentRuleException('invalid_stages', 'Mêlée must be followed by another stage.', 422);
        }
        if ($first === TournamentSystem::SUPER_MELEE && count($systems) !== 1) {
            throw new TournamentRuleException('invalid_stages', 'Super Mêlée stays alone.', 422);
        }
        foreach ($systems as $index => $system) {
            if ($index > 0 && $system->usesIndividualRoster()) {
                throw new TournamentRuleException('invalid_stages', 'Mêlée and Super Mêlée can only open a tournament.', 422);
            }
        }
        for ($index = 1; $index < count($systems); ++$index) {
            if (!in_array($systems[$index], $this->followers($systems[$index - 1]), true)) {
                throw new TournamentRuleException('invalid_stages', 'These stages cannot follow each other.', 422);
            }
        }
    }
}
