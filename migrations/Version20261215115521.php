<?php declare(strict_types=1);

namespace AppMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215115521 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds event_translation.meta_description (the search snippet, apart from the teaser)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event_translation ADD meta_description LONGTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event_translation DROP meta_description');
    }
}
