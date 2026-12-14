<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214223000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add Super Mêlée rounds, registered players and persisted round lineups';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournaments ADD melee_rounds INT DEFAULT NULL');
        $this->addSql('CREATE TABLE tournament_melee_entries (id INT AUTO_INCREMENT NOT NULL, tournament_id INT NOT NULL, player_id INT NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_MELEE_ENTRY_TOURNAMENT (tournament_id), INDEX IDX_MELEE_ENTRY_PLAYER (player_id), UNIQUE INDEX uniq_melee_entry (tournament_id, player_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE tournament_melee_assignments (id INT AUTO_INCREMENT NOT NULL, match_id INT NOT NULL, player_id INT NOT NULL, side SMALLINT NOT NULL, position SMALLINT NOT NULL, INDEX IDX_MELEE_ASSIGNMENT_MATCH (match_id), INDEX IDX_MELEE_ASSIGNMENT_PLAYER (player_id), UNIQUE INDEX uniq_melee_assignment_player (match_id, player_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE tournament_melee_entries ADD CONSTRAINT FK_MELEE_ENTRY_TOURNAMENT FOREIGN KEY (tournament_id) REFERENCES tournaments (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_melee_entries ADD CONSTRAINT FK_MELEE_ENTRY_PLAYER FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_melee_assignments ADD CONSTRAINT FK_MELEE_ASSIGNMENT_MATCH FOREIGN KEY (match_id) REFERENCES tournament_matches (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_melee_assignments ADD CONSTRAINT FK_MELEE_ASSIGNMENT_PLAYER FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournament_melee_assignments DROP FOREIGN KEY FK_MELEE_ASSIGNMENT_MATCH');
        $this->addSql('ALTER TABLE tournament_melee_assignments DROP FOREIGN KEY FK_MELEE_ASSIGNMENT_PLAYER');
        $this->addSql('ALTER TABLE tournament_melee_entries DROP FOREIGN KEY FK_MELEE_ENTRY_TOURNAMENT');
        $this->addSql('ALTER TABLE tournament_melee_entries DROP FOREIGN KEY FK_MELEE_ENTRY_PLAYER');
        $this->addSql('DROP TABLE tournament_melee_assignments');
        $this->addSql('DROP TABLE tournament_melee_entries');
        $this->addSql('ALTER TABLE tournaments DROP melee_rounds');
    }
}
