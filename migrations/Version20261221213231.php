<?php declare(strict_types=1);

namespace AppMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221213231 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds the member who added a reported item to the item report';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE item_report ADD item_author_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE item_report ADD CONSTRAINT FK_42D6024BFAAFE5EB FOREIGN KEY (item_author_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_42D6024BFAAFE5EB ON item_report (item_author_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE item_report DROP FOREIGN KEY FK_42D6024BFAAFE5EB');
        $this->addSql('DROP INDEX IDX_42D6024BFAAFE5EB ON item_report');
        $this->addSql('ALTER TABLE item_report DROP item_author_id');
    }
}
