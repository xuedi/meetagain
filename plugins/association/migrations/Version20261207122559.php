<?php declare(strict_types=1);

namespace PluginAssociationMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207122559 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Association assembly - assemblies, agenda items, the frozen convocation, deliveries and the virtual-assembly record';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE plg_association_agenda_item (id INT AUTO_INCREMENT NOT NULL, position INT NOT NULL, title VARCHAR(191) NOT NULL, description LONGTEXT DEFAULT NULL, assembly_id INT NOT NULL, INDEX IDX_6A0DFDBFCA2E7D4C (assembly_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_assembly (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(191) NOT NULL, form VARCHAR(16) NOT NULL, access_instructions LONGTEXT DEFAULT NULL, locale VARCHAR(8) NOT NULL, state VARCHAR(16) NOT NULL, cancelled_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, event_id INT DEFAULT NULL, UNIQUE INDEX uniq_association_assembly_event (event_id), INDEX IDX_F463755832C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_convocation (id INT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, checksum VARCHAR(64) NOT NULL, locale VARCHAR(8) NOT NULL, meeting_starts_at DATETIME NOT NULL, notice_days INT DEFAULT NULL, bylaws_label VARCHAR(191) DEFAULT NULL, jurisdiction VARCHAR(8) NOT NULL, rulebook_version VARCHAR(32) NOT NULL, dispatcher_name VARCHAR(191) NOT NULL, dispatcher_office VARCHAR(191) DEFAULT NULL, dispatched_at DATETIME NOT NULL, assembly_id INT NOT NULL, dispatched_by_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_8808458ECA2E7D4C (assembly_id), INDEX IDX_8808458E4FF50408 (dispatched_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_delivery (id INT AUTO_INCREMENT NOT NULL, channel VARCHAR(16) NOT NULL, address VARCHAR(500) DEFAULT NULL, delivered_on DATE DEFAULT NULL, note VARCHAR(191) DEFAULT NULL, created_at DATETIME NOT NULL, assembly_id INT NOT NULL, member_id INT NOT NULL, UNIQUE INDEX uniq_association_delivery_member (assembly_id, member_id), INDEX IDX_D9EB7643CA2E7D4C (assembly_id), INDEX IDX_D9EB76437597D3FE (member_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'ALTER TABLE plg_association_agenda_item ADD CONSTRAINT FK_6A0DFDBFCA2E7D4C FOREIGN KEY (assembly_id) REFERENCES plg_association_assembly (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_assembly ADD CONSTRAINT FK_F463755832C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_assembly ADD CONSTRAINT FK_F463755871F7E88B FOREIGN KEY (event_id) REFERENCES event (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_convocation ADD CONSTRAINT FK_8808458ECA2E7D4C FOREIGN KEY (assembly_id) REFERENCES plg_association_assembly (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_convocation ADD CONSTRAINT FK_8808458E4FF50408 FOREIGN KEY (dispatched_by_id) REFERENCES `user` (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_delivery ADD CONSTRAINT FK_D9EB7643CA2E7D4C FOREIGN KEY (assembly_id) REFERENCES plg_association_assembly (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_delivery ADD CONSTRAINT FK_D9EB76437597D3FE FOREIGN KEY (member_id) REFERENCES plg_association_member (id) ON DELETE CASCADE',
        );
        $this->addSql('ALTER TABLE plg_association_organization ADD virtual_enabled_on DATE DEFAULT NULL, ADD virtual_enabled_by VARCHAR(191) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plg_association_agenda_item DROP FOREIGN KEY FK_6A0DFDBFCA2E7D4C');
        $this->addSql('ALTER TABLE plg_association_assembly DROP FOREIGN KEY FK_F463755832C8A3DE');
        $this->addSql('ALTER TABLE plg_association_assembly DROP FOREIGN KEY FK_F463755871F7E88B');
        $this->addSql('ALTER TABLE plg_association_convocation DROP FOREIGN KEY FK_8808458ECA2E7D4C');
        $this->addSql('ALTER TABLE plg_association_convocation DROP FOREIGN KEY FK_8808458E4FF50408');
        $this->addSql('ALTER TABLE plg_association_delivery DROP FOREIGN KEY FK_D9EB7643CA2E7D4C');
        $this->addSql('ALTER TABLE plg_association_delivery DROP FOREIGN KEY FK_D9EB76437597D3FE');
        $this->addSql('DROP TABLE plg_association_agenda_item');
        $this->addSql('DROP TABLE plg_association_assembly');
        $this->addSql('DROP TABLE plg_association_convocation');
        $this->addSql('DROP TABLE plg_association_delivery');
        $this->addSql('ALTER TABLE plg_association_organization DROP virtual_enabled_on, DROP virtual_enabled_by');
    }
}
