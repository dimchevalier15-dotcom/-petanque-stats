<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Player;
use App\Entity\Tournament;
use App\Entity\TournamentTeam;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class TournamentTeamTest extends TestCase
{
    public function testDisplayNameUsesLastNameAndFirstInitialWhenTheTeamNameIsEmpty(): void
    {
        $team = new TournamentTeam($this->tournament(), '');
        $players = [
            new Player('Dimitri', 'Chevalier', 'Dimitri'),
            new Player('Paul', 'Martin', 'Paulo'),
        ];

        self::assertSame('Chevalier D. / Martin P.', $team->displayName($players));
    }

    public function testDisplayNameKeepsACustomTeamName(): void
    {
        $named = new TournamentTeam($this->tournament(), 'Les voisins');

        self::assertSame('Les voisins', $named->displayName([new Player('Dimitri', 'Chevalier', 'Dimitri')]));
    }

    private function tournament(): Tournament
    {
        return new Tournament(
            'Coupe club',
            null,
            1,
            3,
            2,
            1,
            true,
            4,
            [],
            null,
            null,
            new User('admin@example.com'),
        );
    }
}
