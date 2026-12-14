<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214233000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep tournament_members for administrators only';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM tournament_members WHERE is_admin = 0');
    }

    public function down(Schema $schema): void
    {
    }
}
