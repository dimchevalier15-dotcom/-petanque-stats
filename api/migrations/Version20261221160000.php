<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename reserved tournament_stages.system column';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("SET @exists := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tournament_stages' AND COLUMN_NAME = 'system')");
        $this->addSql("SET @sql := IF(@exists > 0, 'ALTER TABLE tournament_stages CHANGE `system` system_name VARCHAR(32) NOT NULL', 'SELECT 1')");
        $this->addSql('PREPARE stmt FROM @sql');
        $this->addSql('EXECUTE stmt');
        $this->addSql('DEALLOCATE PREPARE stmt');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
