<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store the tournament format settings and free-text rules';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournaments ADD swiss_rounds INT DEFAULT NULL, ADD playoff_qualifiers INT DEFAULT NULL, ADD rules LONGTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournaments DROP swiss_rounds, DROP playoff_qualifiers, DROP rules');
    }
}
