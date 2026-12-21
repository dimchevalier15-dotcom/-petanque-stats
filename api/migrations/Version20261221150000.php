<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rebuild tournament tables around successive stages';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('SET FOREIGN_KEY_CHECKS = 0');
        $this->addSql('DROP TABLE IF EXISTS tournament_melee_assignments');
        $this->addSql('DROP TABLE IF EXISTS tournament_melee_entries');
        $this->addSql('DROP TABLE IF EXISTS tournament_championship_pairings');
        $this->addSql('DROP TABLE IF EXISTS tournament_day_team_slots');
        $this->addSql('DROP TABLE IF EXISTS tournament_matches');
        $this->addSql('DROP TABLE IF EXISTS tournament_day_fake_teams');
        $this->addSql('DROP TABLE IF EXISTS tournament_days');
        $this->addSql('DROP TABLE IF EXISTS tournament_slovak_slots');
        $this->addSql('DROP TABLE IF EXISTS tournament_stage_entries');
        $this->addSql('DROP TABLE IF EXISTS tournament_stages');
        $this->addSql('DROP TABLE IF EXISTS tournament_team_players');
        $this->addSql('DROP TABLE IF EXISTS tournament_teams');
        $this->addSql('DROP TABLE IF EXISTS tournament_members');
        $this->addSql('DROP TABLE IF EXISTS tournaments');
        $this->addSql('SET FOREIGN_KEY_CHECKS = 1');

        $this->addSql('CREATE TABLE tournaments (id INT AUTO_INCREMENT NOT NULL, created_by_user_id INT NOT NULL, public_uuid VARCHAR(36) NOT NULL, name VARCHAR(120) NOT NULL, description LONGTEXT DEFAULT NULL, status VARCHAR(20) NOT NULL, min_players_per_team INT NOT NULL, max_players_per_team INT NOT NULL, points_for_win INT NOT NULL, points_for_draw INT NOT NULL, draws_allowed TINYINT(1) NOT NULL, number_of_lanes INT NOT NULL, excluded_lane_numbers JSON NOT NULL, rules LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', starts_at DATE DEFAULT NULL COMMENT \'(DC2Type:date_immutable)\', ends_at DATE DEFAULT NULL COMMENT \'(DC2Type:date_immutable)\', UNIQUE INDEX uniq_tournament_public_uuid (public_uuid), INDEX IDX_TOURNAMENT_CREATOR (created_by_user_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE tournament_members (id INT AUTO_INCREMENT NOT NULL, tournament_id INT NOT NULL, user_id INT NOT NULL, is_admin TINYINT(1) NOT NULL, created_at DATETIME NOT NULL, INDEX IDX_TOURNAMENT_MEMBER_TOURNAMENT (tournament_id), INDEX IDX_TOURNAMENT_MEMBER_USER (user_id), UNIQUE INDEX uniq_tournament_member (tournament_id, user_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE tournament_teams (id INT AUTO_INCREMENT NOT NULL, tournament_id INT NOT NULL, name VARCHAR(120) NOT NULL, created_at DATETIME NOT NULL, seeding_weight INT DEFAULT NULL, INDEX IDX_TOURNAMENT_TEAM_TOURNAMENT (tournament_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE tournament_team_players (id INT AUTO_INCREMENT NOT NULL, team_id INT NOT NULL, tournament_id INT NOT NULL, player_id INT NOT NULL, created_at DATETIME NOT NULL, INDEX IDX_TOURNAMENT_TEAM_PLAYER_TEAM (team_id), INDEX IDX_TOURNAMENT_TEAM_PLAYER_TOURNAMENT (tournament_id), INDEX IDX_TOURNAMENT_TEAM_PLAYER_PLAYER (player_id), UNIQUE INDEX uniq_tournament_team_player (team_id, player_id), UNIQUE INDEX uniq_tournament_player (tournament_id, player_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE tournament_stages (id INT AUTO_INCREMENT NOT NULL, tournament_id INT NOT NULL, position SMALLINT NOT NULL, system_name VARCHAR(32) NOT NULL, status VARCHAR(20) NOT NULL, settings JSON NOT NULL, INDEX IDX_TOURNAMENT_STAGE_TOURNAMENT (tournament_id), UNIQUE INDEX uniq_tournament_stage_position (tournament_id, position), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE tournament_stage_entries (id INT AUTO_INCREMENT NOT NULL, stage_id INT NOT NULL, team_id INT NOT NULL, seed_rank INT NOT NULL, group_number INT NOT NULL, tie_break_order INT NOT NULL, INDEX IDX_STAGE_ENTRY_STAGE (stage_id), INDEX IDX_STAGE_ENTRY_TEAM (team_id), UNIQUE INDEX uniq_stage_entry_team (stage_id, team_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE tournament_days (id INT AUTO_INCREMENT NOT NULL, tournament_id INT NOT NULL, stage_id INT NOT NULL, number INT NOT NULL, phase VARCHAR(32) NOT NULL, status VARCHAR(20) NOT NULL, playoff_round VARCHAR(20) DEFAULT NULL, excluded_lane_numbers JSON NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', closed_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', bye_team_ids JSON DEFAULT NULL, exempt_team_ids JSON DEFAULT NULL, draw_order JSON DEFAULT NULL, bracket_key VARCHAR(64) DEFAULT NULL, rank_from INT DEFAULT NULL, rank_to INT DEFAULT NULL, INDEX IDX_TOURNAMENT_DAY_TOURNAMENT (tournament_id), INDEX IDX_TOURNAMENT_DAY_STAGE (stage_id), UNIQUE INDEX uniq_tournament_day_number (stage_id, number), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE tournament_day_fake_teams (id INT AUTO_INCREMENT NOT NULL, day_id INT NOT NULL, name VARCHAR(120) NOT NULL, INDEX IDX_FAKE_TEAM_DAY (day_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE tournament_day_team_slots (id INT AUTO_INCREMENT NOT NULL, day_id INT NOT NULL, team_id INT NOT NULL, match_id INT NOT NULL, INDEX IDX_DAY_TEAM_SLOT_DAY (day_id), INDEX IDX_DAY_TEAM_SLOT_TEAM (team_id), INDEX IDX_DAY_TEAM_SLOT_MATCH (match_id), UNIQUE INDEX uniq_tournament_day_team (day_id, team_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE tournament_matches (id INT AUTO_INCREMENT NOT NULL, tournament_id INT NOT NULL, day_id INT NOT NULL, team1_id INT DEFAULT NULL, team2_id INT DEFAULT NULL, fake_team1_id INT DEFAULT NULL, fake_team2_id INT DEFAULT NULL, championship_team_low_id INT DEFAULT NULL, championship_team_high_id INT DEFAULT NULL, score1 INT DEFAULT NULL, score2 INT DEFAULT NULL, lane_number INT NOT NULL, wave INT DEFAULT 1 NOT NULL, status VARCHAR(20) NOT NULL, fictional TINYINT(1) NOT NULL, phase VARCHAR(32) NOT NULL, playoff_round VARCHAR(20) DEFAULT NULL, playoff_slot INT DEFAULT NULL, home_source_match_id INT DEFAULT NULL, away_source_match_id INT DEFAULT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', updated_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX idx_tournament_match_day (day_id), INDEX idx_tournament_match_phase (tournament_id, phase), INDEX IDX_MATCH_TEAM1 (team1_id), INDEX IDX_MATCH_TEAM2 (team2_id), INDEX IDX_MATCH_FAKE1 (fake_team1_id), INDEX IDX_MATCH_FAKE2 (fake_team2_id), INDEX IDX_MATCH_HOME_SOURCE (home_source_match_id), INDEX IDX_MATCH_AWAY_SOURCE (away_source_match_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE tournament_melee_entries (id INT AUTO_INCREMENT NOT NULL, tournament_id INT NOT NULL, player_id INT NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_MELEE_ENTRY_TOURNAMENT (tournament_id), INDEX IDX_MELEE_ENTRY_PLAYER (player_id), UNIQUE INDEX uniq_melee_entry (tournament_id, player_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE tournament_melee_assignments (id INT AUTO_INCREMENT NOT NULL, match_id INT NOT NULL, player_id INT NOT NULL, side SMALLINT NOT NULL, position SMALLINT NOT NULL, INDEX IDX_MELEE_ASSIGNMENT_MATCH (match_id), INDEX IDX_MELEE_ASSIGNMENT_PLAYER (player_id), UNIQUE INDEX uniq_melee_assignment_player (match_id, player_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('ALTER TABLE tournaments ADD CONSTRAINT FK_TOURNAMENT_CREATOR FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE tournament_members ADD CONSTRAINT FK_TOURNAMENT_MEMBER_TOURNAMENT FOREIGN KEY (tournament_id) REFERENCES tournaments (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_members ADD CONSTRAINT FK_TOURNAMENT_MEMBER_USER FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_teams ADD CONSTRAINT FK_TOURNAMENT_TEAM_TOURNAMENT FOREIGN KEY (tournament_id) REFERENCES tournaments (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_team_players ADD CONSTRAINT FK_TOURNAMENT_TEAM_PLAYER_TEAM FOREIGN KEY (team_id) REFERENCES tournament_teams (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_team_players ADD CONSTRAINT FK_TOURNAMENT_TEAM_PLAYER_TOURNAMENT FOREIGN KEY (tournament_id) REFERENCES tournaments (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_team_players ADD CONSTRAINT FK_TOURNAMENT_TEAM_PLAYER_PLAYER FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_stages ADD CONSTRAINT FK_TOURNAMENT_STAGE_TOURNAMENT FOREIGN KEY (tournament_id) REFERENCES tournaments (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_stage_entries ADD CONSTRAINT FK_STAGE_ENTRY_STAGE FOREIGN KEY (stage_id) REFERENCES tournament_stages (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_stage_entries ADD CONSTRAINT FK_STAGE_ENTRY_TEAM FOREIGN KEY (team_id) REFERENCES tournament_teams (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_days ADD CONSTRAINT FK_TOURNAMENT_DAY_TOURNAMENT FOREIGN KEY (tournament_id) REFERENCES tournaments (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_days ADD CONSTRAINT FK_TOURNAMENT_DAY_STAGE FOREIGN KEY (stage_id) REFERENCES tournament_stages (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_day_fake_teams ADD CONSTRAINT FK_FAKE_TEAM_DAY FOREIGN KEY (day_id) REFERENCES tournament_days (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_matches ADD CONSTRAINT FK_TOURNAMENT_MATCH_TOURNAMENT FOREIGN KEY (tournament_id) REFERENCES tournaments (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_matches ADD CONSTRAINT FK_TOURNAMENT_MATCH_DAY FOREIGN KEY (day_id) REFERENCES tournament_days (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_matches ADD CONSTRAINT FK_TOURNAMENT_MATCH_TEAM1 FOREIGN KEY (team1_id) REFERENCES tournament_teams (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE tournament_matches ADD CONSTRAINT FK_TOURNAMENT_MATCH_TEAM2 FOREIGN KEY (team2_id) REFERENCES tournament_teams (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE tournament_matches ADD CONSTRAINT FK_TOURNAMENT_MATCH_FAKE1 FOREIGN KEY (fake_team1_id) REFERENCES tournament_day_fake_teams (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_matches ADD CONSTRAINT FK_TOURNAMENT_MATCH_FAKE2 FOREIGN KEY (fake_team2_id) REFERENCES tournament_day_fake_teams (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_matches ADD CONSTRAINT FK_TOURNAMENT_MATCH_HOME_SOURCE FOREIGN KEY (home_source_match_id) REFERENCES tournament_matches (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE tournament_matches ADD CONSTRAINT FK_TOURNAMENT_MATCH_AWAY_SOURCE FOREIGN KEY (away_source_match_id) REFERENCES tournament_matches (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE tournament_day_team_slots ADD CONSTRAINT FK_DAY_TEAM_SLOT_DAY FOREIGN KEY (day_id) REFERENCES tournament_days (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_day_team_slots ADD CONSTRAINT FK_DAY_TEAM_SLOT_TEAM FOREIGN KEY (team_id) REFERENCES tournament_teams (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_day_team_slots ADD CONSTRAINT FK_DAY_TEAM_SLOT_MATCH FOREIGN KEY (match_id) REFERENCES tournament_matches (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_melee_entries ADD CONSTRAINT FK_MELEE_ENTRY_TOURNAMENT FOREIGN KEY (tournament_id) REFERENCES tournaments (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_melee_entries ADD CONSTRAINT FK_MELEE_ENTRY_PLAYER FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_melee_assignments ADD CONSTRAINT FK_MELEE_ASSIGNMENT_MATCH FOREIGN KEY (match_id) REFERENCES tournament_matches (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tournament_melee_assignments ADD CONSTRAINT FK_MELEE_ASSIGNMENT_PLAYER FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
