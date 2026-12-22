<?php declare(strict_types=1);

namespace AppMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Stores why and since when an account is restricted';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD restriction_reason LONGTEXT DEFAULT NULL, ADD restricted_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP restriction_reason, DROP restricted_at');
    }
}
