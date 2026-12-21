<?php

declare(strict_types=1);

namespace App\Service\Tournament\Stage;

use App\Enum\TournamentSystem;
use App\Service\Tournament\TournamentRuleException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final class StageRegistry
{
    /**
     * @param iterable<StageEngine> $engines
     */
    public function __construct(
        #[AutowireIterator('app.tournament.stage_engine')]
        private iterable $engines,
    ) {
    }

    public function for(TournamentSystem $system): StageEngine
    {
        foreach ($this->engines as $engine) {
            if ($engine->supports($system)) {
                return $engine;
            }
        }

        throw new TournamentRuleException('invalid_format', 'The tournament system is unknown.', 422);
    }
}
