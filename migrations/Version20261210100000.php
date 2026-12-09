<?php declare(strict_types=1);

namespace AppMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds comment.notified_at: when the author sent the comment to the target\'s audience by email';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE comment ADD notified_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE comment DROP notified_at');
    }
}
