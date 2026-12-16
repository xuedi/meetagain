<?php declare(strict_types=1);

namespace AppMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds event.announcement_sent_at (the one-time announcement of a one-off event)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event ADD announcement_sent_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event DROP announcement_sent_at');
    }
}
