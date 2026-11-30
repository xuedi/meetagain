<?php declare(strict_types=1);

namespace PluginAssociationMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130173820 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Association offices - the positions the bylaws create and the terms of office that fill them';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE plg_association_office (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(191) NOT NULL, seats INT DEFAULT 1 NOT NULL, board TINYINT DEFAULT 0 NOT NULL, access VARCHAR(16) DEFAULT \'none\' NOT NULL, term_years INT DEFAULT NULL, position INT DEFAULT 0 NOT NULL, archived TINYINT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, INDEX IDX_E486A91B32C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_term (id INT AUTO_INCREMENT NOT NULL, starts_on DATE NOT NULL, planned_end_on DATE DEFAULT NULL, ended_on DATE DEFAULT NULL, end_reason VARCHAR(16) DEFAULT NULL, created_at DATETIME NOT NULL, office_id INT NOT NULL, member_id INT NOT NULL, INDEX IDX_A734105FFFA0C224 (office_id), INDEX IDX_A734105F7597D3FE (member_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'ALTER TABLE plg_association_office ADD CONSTRAINT FK_E486A91B32C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_term ADD CONSTRAINT FK_A734105FFFA0C224 FOREIGN KEY (office_id) REFERENCES plg_association_office (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_term ADD CONSTRAINT FK_A734105F7597D3FE FOREIGN KEY (member_id) REFERENCES plg_association_member (id) ON DELETE CASCADE',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE plg_association_term');
        $this->addSql('DROP TABLE plg_association_office');
    }
}
