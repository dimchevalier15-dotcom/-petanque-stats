<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tournaments can record the country where they take place';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournaments ADD country_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE tournaments ADD CONSTRAINT FK_TOURNAMENT_COUNTRY FOREIGN KEY (country_id) REFERENCES countries (id)');
        $this->addSql('CREATE INDEX IDX_TOURNAMENT_COUNTRY ON tournaments (country_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournaments DROP FOREIGN KEY FK_TOURNAMENT_COUNTRY');
        $this->addSql('DROP INDEX IDX_TOURNAMENT_COUNTRY ON tournaments');
        $this->addSql('ALTER TABLE tournaments DROP country_id');
    }
}
