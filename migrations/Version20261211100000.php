<?php declare(strict_types=1);

namespace AppMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds event.online_url: the meeting link of an online or hybrid event, shown to members only';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event ADD online_url VARCHAR(500) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event DROP online_url');
    }
}
