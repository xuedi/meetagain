<?php declare(strict_types=1);

namespace AppMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Override;

final class Version20261231120000 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Lets a member be linked to more than one host';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IDX_CF2713FDA76ED395 ON host (user_id)');
        $this->addSql('DROP INDEX UNIQ_CF2713FDA76ED395 ON host');
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql('CREATE UNIQUE INDEX UNIQ_CF2713FDA76ED395 ON host (user_id)');
        $this->addSql('DROP INDEX IDX_CF2713FDA76ED395 ON host');
    }
}
