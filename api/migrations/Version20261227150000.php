<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Players can exclude a tournament from their own record';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournament_team_players ADD counted TINYINT(1) DEFAULT 1 NOT NULL');
        $this->addSql('ALTER TABLE tournament_melee_entries ADD counted TINYINT(1) DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournament_team_players DROP counted');
        $this->addSql('ALTER TABLE tournament_melee_entries DROP counted');
    }
}
