<?php

declare(strict_types=1);

namespace App\Command\Cypress;

use App\Entity\Player;
use App\Entity\User;
use App\Enum\UserRole;
use App\Repository\PlayerRepository;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Deterministic dataset for the Cypress E2E suite.
 *
 * Only the dedicated Cypress database may receive these rows: development data must never be
 * reused, and test identifiers must stay stable so the specs can rely on them.
 */
#[AsCommand(
    name: 'app:cypress:load-fixtures',
    description: 'Load the deterministic Cypress fixtures into the dedicated Cypress database.',
)]
final class LoadCypressFixturesCommand extends Command
{
    public const USER_EMAIL = 'cypress@petanque.test';
    public const USER_PASSWORD = 'cypress-password';

    /** @var list<array{firstName: string, lastName: string}> */
    private const PLAYERS = [
        ['firstName' => 'Cypress', 'lastName' => 'Alpha'],
        ['firstName' => 'Cypress', 'lastName' => 'Bravo'],
        ['firstName' => 'Cypress', 'lastName' => 'Charlie'],
        ['firstName' => 'Cypress', 'lastName' => 'Delta'],
    ];

    public function __construct(
        private readonly CypressDatabaseGuard $guard,
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly PlayerRepository $players,
        private readonly UserPasswordHasherInterface $passwordHasher,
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
            $io->error('Refusing to load fixtures: this is not the Cypress database.');

            return Command::FAILURE;
        }

        $user = $this->users->findOneByEmail(self::USER_EMAIL);
        if ($user === null) {
            $user = new User(self::USER_EMAIL);
            $this->em->persist($user);
        }

        // The password is always rewritten so the documented credentials stay valid.
        $user->setPassword($this->passwordHasher->hashPassword($user, self::USER_PASSWORD));
        if (!$user->isEmailVerified()) {
            $user->markEmailVerified(new DateTimeImmutable());
        }
        $user->setRole(UserRole::TOURNAMENT_ORGANIZER);
        $this->em->flush();

        $createdPlayers = 0;
        foreach ([...self::PLAYERS, ...$this->tournamentRosterPlayers()] as $definition) {
            if ($this->findPlayer($definition['firstName'], $definition['lastName']) !== null) {
                continue;
            }

            $player = new Player(
                firstName: $definition['firstName'],
                lastName: $definition['lastName'],
                nickname: $definition['lastName'],
            );
            $player->setUser(null);
            $player->setClub(null);
            $this->em->persist($player);
            $createdPlayers++;
        }

        $this->em->flush();

        $this->linkUserPlayer($user);

        $io->success(\sprintf(
            'Cypress fixtures ready: %d player(s) created, user "%s".',
            $createdPlayers,
            self::USER_EMAIL,
        ));

        return Command::SUCCESS;
    }

    /**
     * The account plays in the match, so it needs its own Player exactly like a real registration.
     */
    private function linkUserPlayer(User $user): void
    {
        $linked = $this->players->findOneByUserId((int) $user->getId());
        if ($linked !== null) {
            return;
        }

        $player = $this->findPlayer('Cypress', 'Alpha');
        if ($player === null) {
            return;
        }

        $player->setUser($user);
        $this->em->flush();
    }

    private function findPlayer(string $firstName, string $lastName): ?Player
    {
        return $this->players->findOneBy([
            'firstName' => $firstName,
            'lastName' => $lastName,
        ]);
    }

    /**
     * @return list<array{firstName: string, lastName: string}>
     */
    private function tournamentRosterPlayers(): array
    {
        $players = [];
        for ($index = 1; $index <= 40; ++$index) {
            $players[] = [
                'firstName' => 'Tournoi',
                'lastName' => \sprintf('T%02d', $index),
            ];
        }

        return $players;
    }
}
