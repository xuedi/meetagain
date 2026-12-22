<?php declare(strict_types=1);

namespace ModuleAcknowledgementMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Acknowledgement module - a version can be mandatory, declining it restricts the member';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mod_acknowledgement_version ADD mandatory TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mod_acknowledgement_version DROP mandatory');
    }
}
