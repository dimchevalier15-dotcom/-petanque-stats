<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add Slovak Masters settings, team seeding and persisted group slots';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournaments ADD slovak_group_count INT DEFAULT NULL, ADD slovak_teams_per_group INT DEFAULT NULL, ADD slovak_qualifiers_per_group INT DEFAULT NULL, ADD slovak_distribution VARCHAR(32) DEFAULT NULL');
        $this->addSql('ALTER TABLE tournament_teams ADD seeding_weight INT DEFAULT NULL');
        $this->addSql('CREATE TABLE tournament_slovak_slots (id INT AUTO_INCREMENT NOT NULL, tournament_id INT NOT NULL, team_id INT NOT NULL, group_number INT NOT NULL, seed_rank INT NOT NULL, tie_break_order INT NOT NULL, INDEX IDX_SLOVAK_SLOT_TOURNAMENT (tournament_id), INDEX IDX_SLOVAK_SLOT_TEAM (team_id), UNIQUE INDEX uniq_slovak_slot_team (tournament_id, team_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE tournament_slovak_slots ADD CONSTRAINT FK_SLOVAK_SLOT_TOURNAMENT FOREIGN KEY (tournament_id) REFERENCES tournaments (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_slovak_slots ADD CONSTRAINT FK_SLOVAK_SLOT_TEAM FOREIGN KEY (team_id) REFERENCES tournament_teams (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournament_slovak_slots DROP FOREIGN KEY FK_SLOVAK_SLOT_TOURNAMENT');
        $this->addSql('ALTER TABLE tournament_slovak_slots DROP FOREIGN KEY FK_SLOVAK_SLOT_TEAM');
        $this->addSql('DROP TABLE tournament_slovak_slots');
        $this->addSql('ALTER TABLE tournament_teams DROP seeding_weight');
        $this->addSql('ALTER TABLE tournaments DROP slovak_group_count, DROP slovak_teams_per_group, DROP slovak_qualifiers_per_group, DROP slovak_distribution');
    }
}
