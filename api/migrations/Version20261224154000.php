<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224154000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep withdrawn Super Mêlée players for the ranking';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournament_melee_entries ADD withdrawn TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournament_melee_entries DROP withdrawn');
    }
}
