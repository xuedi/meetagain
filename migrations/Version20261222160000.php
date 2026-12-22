<?php declare(strict_types=1);

namespace AppMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Stores which restriction a support request is about';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE support_request ADD restriction VARCHAR(64) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE support_request DROP restriction');
    }
}
