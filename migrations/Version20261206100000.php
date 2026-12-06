<?php declare(strict_types=1);

namespace AppMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds user.date_style and user.time_style: a member\'s own date and time format, null to follow the default';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` ADD date_style VARCHAR(20) DEFAULT NULL, ADD time_style VARCHAR(8) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` DROP date_style, DROP time_style');
    }
}
