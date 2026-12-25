<?php

declare(strict_types=1);

namespace App\Command\Cypress;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Read-only gate used by the shell orchestration before any destructive step.
 *
 * It succeeds only when the configured database *and* the live connection both point at the
 * dedicated Cypress database. Nothing is written, so it is safe to run at any time.
 */
#[AsCommand(
    name: 'app:cypress:check-database',
    description: 'Fail unless the live connection targets the dedicated Cypress database.',
)]
final class CheckCypressDatabaseCommand extends Command
{
    public function __construct(private readonly CypressDatabaseGuard $guard)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $violations = $this->guard->liveViolations();
        if ($violations !== []) {
            foreach ($violations as $violation) {
                $io->error($violation);
            }

            return Command::FAILURE;
        }

        $io->success(\sprintf('Connected to "%s".', CypressDatabaseGuard::DATABASE));

        return Command::SUCCESS;
    }
}
