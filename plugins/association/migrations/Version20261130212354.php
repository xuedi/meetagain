<?php declare(strict_types=1);

namespace PluginAssociationMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130212354 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Association data protection - privacy notice versions, the export log, two more consents, the notice date, the retention clock and its settings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE plg_association_privacy_notice (id INT AUTO_INCREMENT NOT NULL, version INT NOT NULL, locale VARCHAR(8) NOT NULL, body LONGTEXT NOT NULL, checksum VARCHAR(64) NOT NULL, published_on DATE NOT NULL, published_by VARCHAR(191) NOT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, UNIQUE INDEX uniq_association_privacy_notice_version (organization_id, version), INDEX IDX_60DD47EA32C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_register_export (id INT AUTO_INCREMENT NOT NULL, exported_at DATETIME NOT NULL, exporter_name VARCHAR(191) NOT NULL, purpose VARCHAR(32) NOT NULL, reason LONGTEXT DEFAULT NULL, fields JSON NOT NULL, row_count INT NOT NULL, organization_id INT NOT NULL, exporter_id INT DEFAULT NULL, requester_id INT DEFAULT NULL, INDEX idx_association_register_export_at (organization_id, exported_at), INDEX IDX_BADEF19632C8A3DE (organization_id), INDEX IDX_BADEF196B4523DE5 (exporter_id), INDEX IDX_BADEF196ED442CF4 (requester_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'ALTER TABLE plg_association_privacy_notice ADD CONSTRAINT FK_60DD47EA32C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_register_export ADD CONSTRAINT FK_BADEF19632C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_register_export ADD CONSTRAINT FK_BADEF196B4523DE5 FOREIGN KEY (exporter_id) REFERENCES `user` (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_register_export ADD CONSTRAINT FK_BADEF196ED442CF4 FOREIGN KEY (requester_id) REFERENCES plg_association_member (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_member ADD photo_consent_on DATE DEFAULT NULL, ADD publication_consent_on DATE DEFAULT NULL, ADD privacy_notice_given_on DATE DEFAULT NULL, ADD pseudonymised_on DATE DEFAULT NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_organization ADD privacy_contact LONGTEXT DEFAULT NULL, ADD data_protection_officer LONGTEXT DEFAULT NULL, ADD recipients LONGTEXT DEFAULT NULL, ADD technical_measures LONGTEXT DEFAULT NULL, ADD former_retention_years SMALLINT DEFAULT NULL, ADD notice_addendum LONGTEXT DEFAULT NULL',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plg_association_privacy_notice DROP FOREIGN KEY FK_60DD47EA32C8A3DE');
        $this->addSql('ALTER TABLE plg_association_register_export DROP FOREIGN KEY FK_BADEF19632C8A3DE');
        $this->addSql('ALTER TABLE plg_association_register_export DROP FOREIGN KEY FK_BADEF196B4523DE5');
        $this->addSql('ALTER TABLE plg_association_register_export DROP FOREIGN KEY FK_BADEF196ED442CF4');
        $this->addSql('DROP TABLE plg_association_privacy_notice');
        $this->addSql('DROP TABLE plg_association_register_export');
        $this->addSql(
            'ALTER TABLE plg_association_member DROP photo_consent_on, DROP publication_consent_on, DROP privacy_notice_given_on, DROP pseudonymised_on',
        );
        $this->addSql(
            'ALTER TABLE plg_association_organization DROP privacy_contact, DROP data_protection_officer, DROP recipients, DROP technical_measures, DROP former_retention_years, DROP notice_addendum',
        );
    }
}
