<?php declare(strict_types=1);

namespace PluginAssociationMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207173314 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Association beyond the annual meeting - the body and circular form of an assembly, section 34 exclusions, recorded circular replies and minority demands';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE plg_association_demand (id INT AUTO_INCREMENT NOT NULL, purpose LONGTEXT NOT NULL, reasons LONGTEXT NOT NULL, initiator_name VARCHAR(191) NOT NULL, started_on DATE NOT NULL, refused_on DATE DEFAULT NULL, refusal_reason LONGTEXT DEFAULT NULL, withdrawn_on DATE DEFAULT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, initiator_id INT DEFAULT NULL, assembly_id INT DEFAULT NULL, INDEX IDX_D25ABB6A32C8A3DE (organization_id), INDEX IDX_D25ABB6A7DB3B714 (initiator_id), INDEX IDX_D25ABB6ACA2E7D4C (assembly_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_exclusion (id INT AUTO_INCREMENT NOT NULL, reason VARCHAR(191) NOT NULL, created_at DATETIME NOT NULL, resolution_id INT NOT NULL, voter_id INT NOT NULL, UNIQUE INDEX uniq_association_exclusion_voter (resolution_id, voter_id), INDEX IDX_FF7D02B812A1C43A (resolution_id), INDEX IDX_FF7D02B8EBB4B8AD (voter_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_supporter (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(191) NOT NULL, member_number INT NOT NULL, channel VARCHAR(8) NOT NULL, signed_on DATE NOT NULL, demand_id INT NOT NULL, member_id INT DEFAULT NULL, recorded_by_id INT DEFAULT NULL, UNIQUE INDEX uniq_association_supporter_member (demand_id, member_id), INDEX IDX_F17C04815D022E59 (demand_id), INDEX IDX_F17C04817597D3FE (member_id), INDEX IDX_F17C0481D05A957B (recorded_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'ALTER TABLE plg_association_demand ADD CONSTRAINT FK_D25ABB6A32C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_demand ADD CONSTRAINT FK_D25ABB6A7DB3B714 FOREIGN KEY (initiator_id) REFERENCES plg_association_member (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_demand ADD CONSTRAINT FK_D25ABB6ACA2E7D4C FOREIGN KEY (assembly_id) REFERENCES plg_association_assembly (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_exclusion ADD CONSTRAINT FK_FF7D02B812A1C43A FOREIGN KEY (resolution_id) REFERENCES plg_association_resolution (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_exclusion ADD CONSTRAINT FK_FF7D02B8EBB4B8AD FOREIGN KEY (voter_id) REFERENCES plg_association_voter (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_supporter ADD CONSTRAINT FK_F17C04815D022E59 FOREIGN KEY (demand_id) REFERENCES plg_association_demand (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_supporter ADD CONSTRAINT FK_F17C04817597D3FE FOREIGN KEY (member_id) REFERENCES plg_association_member (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_supporter ADD CONSTRAINT FK_F17C0481D05A957B FOREIGN KEY (recorded_by_id) REFERENCES `user` (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_assembly ADD body VARCHAR(8) DEFAULT \'members\' NOT NULL, ADD starts_at DATETIME DEFAULT NULL, ADD place VARCHAR(191) DEFAULT NULL, ADD respond_by DATE DEFAULT NULL, ADD circular_kind VARCHAR(24) DEFAULT NULL, ADD circular_wording LONGTEXT DEFAULT NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_cast ADD received_via VARCHAR(8) DEFAULT NULL, ADD received_on DATE DEFAULT NULL, ADD document_checksum VARCHAR(64) DEFAULT NULL, ADD recorded_by_id INT DEFAULT NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_cast ADD CONSTRAINT FK_10834E24D05A957B FOREIGN KEY (recorded_by_id) REFERENCES `user` (id) ON DELETE SET NULL',
        );
        $this->addSql('CREATE INDEX IDX_10834E24D05A957B ON plg_association_cast (recorded_by_id)');
        $this->addSql(
            'ALTER TABLE plg_association_convocation ADD respond_by DATE DEFAULT NULL, CHANGE meeting_starts_at meeting_starts_at DATETIME DEFAULT NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_organization ADD board_virtual_enabled_on DATE DEFAULT NULL, ADD board_virtual_enabled_by VARCHAR(191) DEFAULT NULL',
        );
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE plg_association_demand DROP FOREIGN KEY FK_D25ABB6A32C8A3DE');
        $this->addSql('ALTER TABLE plg_association_demand DROP FOREIGN KEY FK_D25ABB6A7DB3B714');
        $this->addSql('ALTER TABLE plg_association_demand DROP FOREIGN KEY FK_D25ABB6ACA2E7D4C');
        $this->addSql('ALTER TABLE plg_association_exclusion DROP FOREIGN KEY FK_FF7D02B812A1C43A');
        $this->addSql('ALTER TABLE plg_association_exclusion DROP FOREIGN KEY FK_FF7D02B8EBB4B8AD');
        $this->addSql('ALTER TABLE plg_association_supporter DROP FOREIGN KEY FK_F17C04815D022E59');
        $this->addSql('ALTER TABLE plg_association_supporter DROP FOREIGN KEY FK_F17C04817597D3FE');
        $this->addSql('ALTER TABLE plg_association_supporter DROP FOREIGN KEY FK_F17C0481D05A957B');
        $this->addSql('DROP TABLE plg_association_demand');
        $this->addSql('DROP TABLE plg_association_exclusion');
        $this->addSql('DROP TABLE plg_association_supporter');
        $this->addSql('ALTER TABLE plg_association_assembly DROP body, DROP starts_at, DROP place, DROP respond_by, DROP circular_kind, DROP circular_wording');
        $this->addSql('ALTER TABLE plg_association_cast DROP FOREIGN KEY FK_10834E24D05A957B');
        $this->addSql('DROP INDEX IDX_10834E24D05A957B ON plg_association_cast');
        $this->addSql('ALTER TABLE plg_association_cast DROP received_via, DROP received_on, DROP document_checksum, DROP recorded_by_id');
        $this->addSql('ALTER TABLE plg_association_convocation DROP respond_by, CHANGE meeting_starts_at meeting_starts_at DATETIME NOT NULL');
        $this->addSql('ALTER TABLE plg_association_organization DROP board_virtual_enabled_on, DROP board_virtual_enabled_by');
    }
}
