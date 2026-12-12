<?php declare(strict_types=1);

namespace AppMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds user.hidden_info_panels (the info sidebars a member has hidden)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` ADD hidden_info_panels JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` DROP hidden_info_panels');
    }
}
