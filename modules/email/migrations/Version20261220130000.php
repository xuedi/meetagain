<?php declare(strict_types=1);

namespace ModuleEmailMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Email queue - the reply address a queued mail is sent with';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mod_email_queue ADD reply_to VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mod_email_queue DROP reply_to');
    }
}
