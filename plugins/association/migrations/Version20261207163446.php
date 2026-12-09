<?php declare(strict_types=1);

namespace PluginAssociationMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207163446 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Association minutes - the Protokoll versions, their signatures, and register numbers on resolutions';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE plg_association_minutes (id INT AUTO_INCREMENT NOT NULL, version INT NOT NULL, state VARCHAR(16) NOT NULL, notes JSON NOT NULL, signers VARCHAR(32) NOT NULL, body LONGTEXT DEFAULT NULL, checksum VARCHAR(64) DEFAULT NULL, locale VARCHAR(8) NOT NULL, bylaws_label VARCHAR(191) DEFAULT NULL, jurisdiction VARCHAR(8) NOT NULL, rulebook_version VARCHAR(32) NOT NULL, started_at DATETIME NOT NULL, submitted_at DATETIME DEFAULT NULL, frozen_at DATETIME DEFAULT NULL, correction_reason LONGTEXT DEFAULT NULL, meeting_id INT NOT NULL, started_by_id INT DEFAULT NULL, supersedes_id INT DEFAULT NULL, UNIQUE INDEX uniq_association_minutes_version (meeting_id, version), INDEX IDX_C49035A167433D9C (meeting_id), INDEX IDX_C49035A19740C9D5 (started_by_id), INDEX IDX_C49035A17A7685A8 (supersedes_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_signature (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(16) NOT NULL, name VARCHAR(191) NOT NULL, kind VARCHAR(8) NOT NULL, signed_on DATE NOT NULL, recorded_at DATETIME NOT NULL, checksum VARCHAR(64) NOT NULL, minutes_id INT NOT NULL, member_id INT DEFAULT NULL, account_id INT DEFAULT NULL, UNIQUE INDEX uniq_association_signature_role (minutes_id, role), INDEX IDX_5C046B956D8939F6 (minutes_id), INDEX IDX_5C046B957597D3FE (member_id), INDEX IDX_5C046B959B6B5FBA (account_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'ALTER TABLE plg_association_minutes ADD CONSTRAINT FK_C49035A167433D9C FOREIGN KEY (meeting_id) REFERENCES plg_association_meeting (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_minutes ADD CONSTRAINT FK_C49035A19740C9D5 FOREIGN KEY (started_by_id) REFERENCES `user` (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_minutes ADD CONSTRAINT FK_C49035A17A7685A8 FOREIGN KEY (supersedes_id) REFERENCES plg_association_minutes (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_signature ADD CONSTRAINT FK_5C046B956D8939F6 FOREIGN KEY (minutes_id) REFERENCES plg_association_minutes (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_signature ADD CONSTRAINT FK_5C046B957597D3FE FOREIGN KEY (member_id) REFERENCES plg_association_member (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_signature ADD CONSTRAINT FK_5C046B959B6B5FBA FOREIGN KEY (account_id) REFERENCES `user` (id) ON DELETE SET NULL',
        );
        $this->addSql('ALTER TABLE plg_association_resolution ADD register_year INT DEFAULT NULL, ADD register_sequence INT DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_association_resolution_register ON plg_association_resolution (register_year, register_sequence)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE plg_association_minutes DROP FOREIGN KEY FK_C49035A167433D9C');
        $this->addSql('ALTER TABLE plg_association_minutes DROP FOREIGN KEY FK_C49035A19740C9D5');
        $this->addSql('ALTER TABLE plg_association_minutes DROP FOREIGN KEY FK_C49035A17A7685A8');
        $this->addSql('ALTER TABLE plg_association_signature DROP FOREIGN KEY FK_5C046B956D8939F6');
        $this->addSql('ALTER TABLE plg_association_signature DROP FOREIGN KEY FK_5C046B957597D3FE');
        $this->addSql('ALTER TABLE plg_association_signature DROP FOREIGN KEY FK_5C046B959B6B5FBA');
        $this->addSql('DROP TABLE plg_association_minutes');
        $this->addSql('DROP TABLE plg_association_signature');
        $this->addSql('DROP INDEX idx_association_resolution_register ON plg_association_resolution');
        $this->addSql('ALTER TABLE plg_association_resolution DROP register_year, DROP register_sequence');
    }
}
