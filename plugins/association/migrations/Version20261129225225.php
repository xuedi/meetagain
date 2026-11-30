<?php declare(strict_types=1);

namespace PluginAssociationMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129225225 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Association 1.0 - the organisation root keyed by the settings scope, its bylaws versions, membership types and the member register';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE plg_association_organization (id INT AUTO_INCREMENT NOT NULL, scope_id VARCHAR(64) DEFAULT NULL, name VARCHAR(191) NOT NULL, seat VARCHAR(191) DEFAULT NULL, register_court VARCHAR(191) DEFAULT NULL, register_number VARCHAR(64) DEFAULT NULL, jurisdiction VARCHAR(8) DEFAULT \'\' NOT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX uniq_association_organization_scope (scope_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_bylaws (id INT AUTO_INCREMENT NOT NULL, label VARCHAR(191) NOT NULL, adopted_on DATE NOT NULL, in_force_on DATE DEFAULT NULL, parameters JSON NOT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, INDEX IDX_17C694E32C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'ALTER TABLE plg_association_bylaws ADD CONSTRAINT FK_17C694E32C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'CREATE TABLE plg_association_member (id INT AUTO_INCREMENT NOT NULL, member_number INT NOT NULL, first_name VARCHAR(191) NOT NULL, last_name VARCHAR(191) NOT NULL, email VARCHAR(191) DEFAULT NULL, phone VARCHAR(64) DEFAULT NULL, street VARCHAR(191) DEFAULT NULL, postal_code VARCHAR(32) DEFAULT NULL, city VARCHAR(191) DEFAULT NULL, joined_on DATE NOT NULL, notice_received_on DATE DEFAULT NULL, exit_on DATE DEFAULT NULL, exit_reason VARCHAR(16) DEFAULT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, membership_type_id INT DEFAULT NULL, payer_id INT DEFAULT NULL, user_id INT DEFAULT NULL, UNIQUE INDEX uniq_association_member_number (organization_id, member_number), UNIQUE INDEX uniq_association_member_user (organization_id, user_id), INDEX IDX_E033386132C8A3DE (organization_id), INDEX IDX_E03338614CE11AC2 (membership_type_id), INDEX IDX_E0333861C17AD9A9 (payer_id), INDEX IDX_E0333861A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_membership_type (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(191) NOT NULL, archived TINYINT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, INDEX IDX_BC03FD0A32C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'ALTER TABLE plg_association_member ADD CONSTRAINT FK_E033386132C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_member ADD CONSTRAINT FK_E03338614CE11AC2 FOREIGN KEY (membership_type_id) REFERENCES plg_association_membership_type (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_member ADD CONSTRAINT FK_E0333861C17AD9A9 FOREIGN KEY (payer_id) REFERENCES plg_association_member (id) ON DELETE SET NULL',
        );
        $this->addSql('ALTER TABLE plg_association_member ADD CONSTRAINT FK_E0333861A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql(
            'ALTER TABLE plg_association_membership_type ADD CONSTRAINT FK_BC03FD0A32C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE plg_association_member');
        $this->addSql('DROP TABLE plg_association_membership_type');
        $this->addSql('DROP TABLE plg_association_bylaws');
        $this->addSql('DROP TABLE plg_association_organization');
    }
}
