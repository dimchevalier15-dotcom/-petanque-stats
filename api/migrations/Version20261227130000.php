<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tournament registration level: existing tournaments become unrecorded, new ones default to unofficial';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournaments ADD registration VARCHAR(20) DEFAULT \'unofficial\' NOT NULL');
        $this->addSql('UPDATE tournaments SET registration = \'unrecorded\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tournaments DROP registration');
    }
}
