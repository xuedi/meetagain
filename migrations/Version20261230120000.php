<?php declare(strict_types=1);

namespace AppMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Override;

final class Version20261230120000 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Gives the city text of a location a default, because locations are stored without it';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE location ALTER city SET DEFAULT ''");
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE location ALTER city DROP DEFAULT');
    }
}
