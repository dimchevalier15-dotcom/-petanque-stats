<?php

declare(strict_types=1);

namespace App\Command\Cypress;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Empties the Cypress database and nothing else.
 *
 * Every table of the dedicated database is dropped so that the following migrations rebuild a
 * known schema. The database itself is kept: recreating it is the caller's job. The target is
 * verified twice — from configuration and from the live connection — before any DROP statement.
 */
#[AsCommand(
    name: 'app:cypress:reset-database',
    description: 'Drop every table of the dedicated Cypress database (never the development one).',
)]
final class ResetCypressDatabaseCommand extends Command
{
    public function __construct(
        private readonly CypressDatabaseGuard $guard,
        private readonly Connection $connection,
    ) {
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
            $io->error('Refusing to reset: this is not the Cypress database.');

            return Command::FAILURE;
        }

        $schemaManager = $this->connection->createSchemaManager();
        $tables = $schemaManager->listTableNames();

        if ($tables === []) {
            $io->writeln(\sprintf('<info>Database "%s" is already empty.</info>', CypressDatabaseGuard::DATABASE));

            return Command::SUCCESS;
        }

        // Foreign keys would block the drop order: disable the checks for the duration of the reset.
        $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tables as $table) {
                $this->connection->executeStatement(
                    'DROP TABLE IF EXISTS '.$this->connection->quoteIdentifier($table),
                );
            }
        } finally {
            $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }

        $io->success(\sprintf(
            'Dropped %d table(s) from "%s".',
            \count($tables),
            CypressDatabaseGuard::DATABASE,
        ));

        return Command::SUCCESS;
    }
}
