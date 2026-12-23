<?php declare(strict_types=1);

namespace AppMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Empties the command log, which nothing reads or writes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM command_execution_log');
    }

    public function down(Schema $schema): void {}
}
