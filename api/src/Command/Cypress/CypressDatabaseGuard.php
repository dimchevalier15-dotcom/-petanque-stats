<?php

declare(strict_types=1);

namespace App\Command\Cypress;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Safety gate for every Cypress E2E operation that reads or writes data.
 *
 * The E2E suite owns exactly one database. Anything else — the development database above all —
 * must be refused before a single row is touched. This class is the single place where that
 * contract is expressed, so the guard cannot drift between commands.
 */
final class CypressDatabaseGuard
{
    public const DATABASE = 'petanque_cypress';
    public const ENVIRONMENT = 'test';

    public function __construct(
        private readonly KernelInterface $kernel,
        private readonly Connection $connection,
    ) {
    }

    /**
     * Checks that can be answered without opening a connection: the environment and the database
     * name Doctrine is configured to use.
     *
     * @return list<string>
     */
    public function configurationViolations(): array
    {
        $violations = [];

        $environment = $this->kernel->getEnvironment();
        if ($environment !== self::ENVIRONMENT) {
            $violations[] = \sprintf('APP_ENV must be "%s", got "%s".', self::ENVIRONMENT, $environment);
        }

        $configured = $this->configuredDatabase();
        if ($configured !== self::DATABASE) {
            $violations[] = \sprintf(
                'The configured database must be exactly "%s", got "%s".',
                self::DATABASE,
                $configured ?? '(none)',
            );
        }

        return $violations;
    }

    /**
     * Checks that the live connection really points at the Cypress database. Requires the
     * database to exist: call it before any destructive statement, never before its creation.
     *
     * @return list<string>
     */
    public function liveViolations(): array
    {
        $violations = $this->configurationViolations();
        if ($violations !== []) {
            return $violations;
        }

        try {
            $actual = $this->connection->getDatabase();
        } catch (\Throwable $exception) {
            return [\sprintf('Unable to read the active database: %s', $exception->getMessage())];
        }

        if ($actual !== self::DATABASE) {
            $violations[] = \sprintf(
                'The live connection targets "%s", expected "%s".',
                (string) $actual,
                self::DATABASE,
            );
        }

        return $violations;
    }

    private function configuredDatabase(): ?string
    {
        $params = $this->connection->getParams();

        $name = $params['dbname'] ?? null;
        if (\is_string($name) && $name !== '') {
            return $name;
        }

        $path = $params['path'] ?? null;

        return \is_string($path) && $path !== '' ? $path : null;
    }
}
