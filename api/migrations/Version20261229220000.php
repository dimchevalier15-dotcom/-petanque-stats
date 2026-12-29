<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A tracked match can be linked to a tournament match';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE matches ADD tournament_match_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE matches ADD CONSTRAINT FK_MATCH_TOURNAMENT_MATCH FOREIGN KEY (tournament_match_id) REFERENCES tournament_matches (id) ON DELETE SET NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_MATCH_TOURNAMENT_MATCH ON matches (tournament_match_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE matches DROP FOREIGN KEY FK_MATCH_TOURNAMENT_MATCH');
        $this->addSql('DROP INDEX UNIQ_MATCH_TOURNAMENT_MATCH ON matches');
        $this->addSql('ALTER TABLE matches DROP tournament_match_id');
    }
}
