<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store round draws, byes, exempts and match waves';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournament_days ADD bye_team_ids JSON DEFAULT NULL, ADD exempt_team_ids JSON DEFAULT NULL, ADD draw_order JSON DEFAULT NULL, ADD bracket_key VARCHAR(64) DEFAULT NULL, ADD rank_from INT DEFAULT NULL, ADD rank_to INT DEFAULT NULL');
        $this->addSql('ALTER TABLE tournament_matches ADD wave INT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournament_days DROP bye_team_ids, DROP exempt_team_ids, DROP draw_order, DROP bracket_key, DROP rank_from, DROP rank_to');
        $this->addSql('ALTER TABLE tournament_matches DROP wave');
    }
}
