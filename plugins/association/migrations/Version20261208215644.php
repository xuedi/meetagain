<?php declare(strict_types=1);

namespace PluginAssociationMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261208215644 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Association books - legal values, money accounts, categories, bookings with revisions and vouchers, closings, cash counts, reports and audit confirmations, allowances and declarations, reserves, retention holds, the export log, the audit office flag and the DATEV settings';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE plg_association_allowance (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(32) NOT NULL, activity VARCHAR(191) NOT NULL, amount INT NOT NULL, paid_on DATE NOT NULL, created_by VARCHAR(191) NOT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, member_id INT DEFAULT NULL, contact_id INT DEFAULT NULL, booking_id INT DEFAULT NULL, INDEX IDX_9444225732C8A3DE (organization_id), INDEX IDX_944422577597D3FE (member_id), INDEX IDX_94442257E7A1254A (contact_id), INDEX IDX_944422573301C60 (booking_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_allowance_declaration (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(32) NOT NULL, year SMALLINT NOT NULL, elsewhere INT DEFAULT 0 NOT NULL, requested_on DATE DEFAULT NULL, signed_on DATE DEFAULT NULL, online TINYINT DEFAULT 0 NOT NULL, body LONGTEXT DEFAULT NULL, checksum VARCHAR(64) DEFAULT NULL, recorded_by VARCHAR(191) DEFAULT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, member_id INT DEFAULT NULL, contact_id INT DEFAULT NULL, INDEX IDX_B225594132C8A3DE (organization_id), INDEX IDX_B22559417597D3FE (member_id), INDEX IDX_B2255941E7A1254A (contact_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_audit_confirmation (id INT AUTO_INCREMENT NOT NULL, confirmed_on DATE NOT NULL, online TINYINT NOT NULL, recorded_by VARCHAR(191) NOT NULL, created_at DATETIME NOT NULL, report_id INT NOT NULL, member_id INT NOT NULL, UNIQUE INDEX uniq_association_audit_confirmation (report_id, member_id), INDEX IDX_D7599E144BD2A4C0 (report_id), INDEX IDX_D7599E147597D3FE (member_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_booking (id INT AUTO_INCREMENT NOT NULL, booked_on DATE NOT NULL, amount INT NOT NULL, currency VARCHAR(3) NOT NULL, sphere VARCHAR(32) DEFAULT NULL, text VARCHAR(191) NOT NULL, counterparty VARCHAR(140) DEFAULT NULL, voucher_year SMALLINT NOT NULL, voucher_sequence INT NOT NULL, created_by VARCHAR(191) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, organization_id INT NOT NULL, account_id INT NOT NULL, category_id INT DEFAULT NULL, entry_id INT DEFAULT NULL, allocation_id INT DEFAULT NULL, transfer_id INT DEFAULT NULL, reverses_id INT DEFAULT NULL, INDEX idx_association_booking_booked_on (organization_id, booked_on), UNIQUE INDEX uniq_association_booking_voucher (organization_id, voucher_year, voucher_sequence), INDEX IDX_84F792DC32C8A3DE (organization_id), INDEX IDX_84F792DC9B6B5FBA (account_id), INDEX IDX_84F792DC12469DE2 (category_id), INDEX IDX_84F792DCBA364942 (entry_id), INDEX IDX_84F792DC9C83F4B2 (allocation_id), INDEX IDX_84F792DC537048AF (transfer_id), INDEX IDX_84F792DCA6ACD46A (reverses_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_booking_revision (id INT AUTO_INCREMENT NOT NULL, previous JSON NOT NULL, changed_by VARCHAR(191) NOT NULL, changed_at DATETIME NOT NULL, booking_id INT NOT NULL, INDEX IDX_F8CD03943301C60 (booking_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_books_export (id INT AUTO_INCREMENT NOT NULL, exporter VARCHAR(32) NOT NULL, range_start DATE NOT NULL, range_end DATE NOT NULL, fixed TINYINT NOT NULL, booking_count INT NOT NULL, exported_by VARCHAR(191) NOT NULL, exported_at DATETIME NOT NULL, organization_id INT NOT NULL, INDEX IDX_77DA7FA032C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_cash_count (id INT AUTO_INCREMENT NOT NULL, counted_on DATE NOT NULL, denominations JSON NOT NULL, counted INT NOT NULL, book_balance INT NOT NULL, counted_by VARCHAR(191) NOT NULL, witness VARCHAR(191) DEFAULT NULL, checksum VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, account_id INT NOT NULL, difference_id INT DEFAULT NULL, INDEX IDX_37AB45E99B6B5FBA (account_id), INDEX IDX_37AB45E948C6C17F (difference_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_category (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(191) NOT NULL, direction VARCHAR(16) NOT NULL, sphere VARCHAR(32) NOT NULL, role VARCHAR(64) DEFAULT NULL, export_account VARCHAR(16) DEFAULT NULL, position INT DEFAULT 0 NOT NULL, archived TINYINT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, INDEX IDX_E826839232C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_closing (id INT AUTO_INCREMENT NOT NULL, closed_through DATE NOT NULL, previous_through DATE DEFAULT NULL, checksum VARCHAR(64) NOT NULL, previous_checksum VARCHAR(64) DEFAULT NULL, booking_count INT NOT NULL, closed_by VARCHAR(191) NOT NULL, closed_at DATETIME NOT NULL, organization_id INT NOT NULL, UNIQUE INDEX uniq_association_closing_through (organization_id, closed_through), INDEX IDX_31B994B632C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_legal_value (id INT AUTO_INCREMENT NOT NULL, jurisdiction VARCHAR(8) NOT NULL, legal_key VARCHAR(64) NOT NULL, valid_from DATE NOT NULL, value INT NOT NULL, note VARCHAR(191) DEFAULT NULL, created_by VARCHAR(191) NOT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX uniq_association_legal_value (jurisdiction, legal_key, valid_from), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_money_account (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(16) NOT NULL, name VARCHAR(191) NOT NULL, iban VARCHAR(34) DEFAULT NULL, export_account VARCHAR(16) DEFAULT NULL, opening_balance INT DEFAULT 0 NOT NULL, opening_on DATE NOT NULL, closed_on DATE DEFAULT NULL, archived TINYINT DEFAULT 0 NOT NULL, position INT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, event_id INT DEFAULT NULL, INDEX IDX_31AE44A032C8A3DE (organization_id), INDEX IDX_31AE44A071F7E88B (event_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_report (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(16) NOT NULL, range_start DATE NOT NULL, range_end DATE NOT NULL, body LONGTEXT DEFAULT NULL, checksum VARCHAR(64) DEFAULT NULL, bylaws_version VARCHAR(191) DEFAULT NULL, rulebook_version VARCHAR(32) DEFAULT NULL, issued_by VARCHAR(191) DEFAULT NULL, issued_at DATETIME DEFAULT NULL, audited_on DATE DEFAULT NULL, scope LONGTEXT DEFAULT NULL, findings LONGTEXT DEFAULT NULL, objections TINYINT DEFAULT 0 NOT NULL, recommends_discharge TINYINT DEFAULT NULL, drafted_by VARCHAR(191) NOT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, assembly_id INT DEFAULT NULL, INDEX IDX_54F8B59D32C8A3DE (organization_id), INDEX IDX_54F8B59DCA2E7D4C (assembly_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_reserve (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(32) NOT NULL, name VARCHAR(191) NOT NULL, purpose LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, INDEX IDX_7B1B952032C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_reserve_movement (id INT AUTO_INCREMENT NOT NULL, fiscal_year_start DATE NOT NULL, amount INT NOT NULL, note VARCHAR(191) DEFAULT NULL, recorded_by VARCHAR(191) NOT NULL, created_at DATETIME NOT NULL, reserve_id INT NOT NULL, resolution_id INT DEFAULT NULL, INDEX IDX_3BB0DD975913AEBF (reserve_id), INDEX IDX_3BB0DD9712A1C43A (resolution_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_retention_hold (id INT AUTO_INCREMENT NOT NULL, year SMALLINT NOT NULL, reason VARCHAR(32) NOT NULL, note VARCHAR(191) DEFAULT NULL, created_by VARCHAR(191) NOT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, INDEX IDX_4FEA8D1B32C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_voucher (id INT AUTO_INCREMENT NOT NULL, file_name VARCHAR(191) NOT NULL, mime_type VARCHAR(64) NOT NULL, size INT NOT NULL, checksum VARCHAR(64) NOT NULL, storage_key VARCHAR(191) NOT NULL, uploaded_by VARCHAR(191) NOT NULL, uploaded_at DATETIME NOT NULL, booking_id INT NOT NULL, UNIQUE INDEX UNIQ_7769DADA111795A5 (storage_key), INDEX IDX_7769DADA3301C60 (booking_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'ALTER TABLE plg_association_allowance ADD CONSTRAINT FK_9444225732C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_allowance ADD CONSTRAINT FK_944422577597D3FE FOREIGN KEY (member_id) REFERENCES plg_association_member (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_allowance ADD CONSTRAINT FK_94442257E7A1254A FOREIGN KEY (contact_id) REFERENCES plg_association_donor (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_allowance ADD CONSTRAINT FK_944422573301C60 FOREIGN KEY (booking_id) REFERENCES plg_association_booking (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_allowance_declaration ADD CONSTRAINT FK_B225594132C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_allowance_declaration ADD CONSTRAINT FK_B22559417597D3FE FOREIGN KEY (member_id) REFERENCES plg_association_member (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_allowance_declaration ADD CONSTRAINT FK_B2255941E7A1254A FOREIGN KEY (contact_id) REFERENCES plg_association_donor (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_audit_confirmation ADD CONSTRAINT FK_D7599E144BD2A4C0 FOREIGN KEY (report_id) REFERENCES plg_association_report (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_audit_confirmation ADD CONSTRAINT FK_D7599E147597D3FE FOREIGN KEY (member_id) REFERENCES plg_association_member (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_booking ADD CONSTRAINT FK_84F792DC32C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_booking ADD CONSTRAINT FK_84F792DC9B6B5FBA FOREIGN KEY (account_id) REFERENCES plg_association_money_account (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_booking ADD CONSTRAINT FK_84F792DC12469DE2 FOREIGN KEY (category_id) REFERENCES plg_association_category (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_booking ADD CONSTRAINT FK_84F792DCBA364942 FOREIGN KEY (entry_id) REFERENCES plg_association_bank_entry (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_booking ADD CONSTRAINT FK_84F792DC9C83F4B2 FOREIGN KEY (allocation_id) REFERENCES plg_association_allocation (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_booking ADD CONSTRAINT FK_84F792DC537048AF FOREIGN KEY (transfer_id) REFERENCES plg_association_booking (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_booking ADD CONSTRAINT FK_84F792DCA6ACD46A FOREIGN KEY (reverses_id) REFERENCES plg_association_booking (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_booking_revision ADD CONSTRAINT FK_F8CD03943301C60 FOREIGN KEY (booking_id) REFERENCES plg_association_booking (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_books_export ADD CONSTRAINT FK_77DA7FA032C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_cash_count ADD CONSTRAINT FK_37AB45E99B6B5FBA FOREIGN KEY (account_id) REFERENCES plg_association_money_account (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_cash_count ADD CONSTRAINT FK_37AB45E948C6C17F FOREIGN KEY (difference_id) REFERENCES plg_association_booking (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_category ADD CONSTRAINT FK_E826839232C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_closing ADD CONSTRAINT FK_31B994B632C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_money_account ADD CONSTRAINT FK_31AE44A032C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_money_account ADD CONSTRAINT FK_31AE44A071F7E88B FOREIGN KEY (event_id) REFERENCES event (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_report ADD CONSTRAINT FK_54F8B59D32C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_report ADD CONSTRAINT FK_54F8B59DCA2E7D4C FOREIGN KEY (assembly_id) REFERENCES plg_association_assembly (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_reserve ADD CONSTRAINT FK_7B1B952032C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_reserve_movement ADD CONSTRAINT FK_3BB0DD975913AEBF FOREIGN KEY (reserve_id) REFERENCES plg_association_reserve (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_reserve_movement ADD CONSTRAINT FK_3BB0DD9712A1C43A FOREIGN KEY (resolution_id) REFERENCES plg_association_resolution (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_retention_hold ADD CONSTRAINT FK_4FEA8D1B32C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_voucher ADD CONSTRAINT FK_7769DADA3301C60 FOREIGN KEY (booking_id) REFERENCES plg_association_booking (id) ON DELETE CASCADE',
        );
        $this->addSql('ALTER TABLE plg_association_office ADD audits TINYINT DEFAULT 0 NOT NULL');
        $this->addSql(
            'ALTER TABLE plg_association_organization ADD books_closed_through DATE DEFAULT NULL, ADD datev_consultant INT DEFAULT NULL, ADD datev_client INT DEFAULT NULL, ADD datev_account_length SMALLINT DEFAULT 4 NOT NULL',
        );
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE plg_association_allowance DROP FOREIGN KEY FK_9444225732C8A3DE');
        $this->addSql('ALTER TABLE plg_association_allowance DROP FOREIGN KEY FK_944422577597D3FE');
        $this->addSql('ALTER TABLE plg_association_allowance DROP FOREIGN KEY FK_94442257E7A1254A');
        $this->addSql('ALTER TABLE plg_association_allowance DROP FOREIGN KEY FK_944422573301C60');
        $this->addSql('ALTER TABLE plg_association_allowance_declaration DROP FOREIGN KEY FK_B225594132C8A3DE');
        $this->addSql('ALTER TABLE plg_association_allowance_declaration DROP FOREIGN KEY FK_B22559417597D3FE');
        $this->addSql('ALTER TABLE plg_association_allowance_declaration DROP FOREIGN KEY FK_B2255941E7A1254A');
        $this->addSql('ALTER TABLE plg_association_audit_confirmation DROP FOREIGN KEY FK_D7599E144BD2A4C0');
        $this->addSql('ALTER TABLE plg_association_audit_confirmation DROP FOREIGN KEY FK_D7599E147597D3FE');
        $this->addSql('ALTER TABLE plg_association_booking DROP FOREIGN KEY FK_84F792DC32C8A3DE');
        $this->addSql('ALTER TABLE plg_association_booking DROP FOREIGN KEY FK_84F792DC9B6B5FBA');
        $this->addSql('ALTER TABLE plg_association_booking DROP FOREIGN KEY FK_84F792DC12469DE2');
        $this->addSql('ALTER TABLE plg_association_booking DROP FOREIGN KEY FK_84F792DCBA364942');
        $this->addSql('ALTER TABLE plg_association_booking DROP FOREIGN KEY FK_84F792DC9C83F4B2');
        $this->addSql('ALTER TABLE plg_association_booking DROP FOREIGN KEY FK_84F792DC537048AF');
        $this->addSql('ALTER TABLE plg_association_booking DROP FOREIGN KEY FK_84F792DCA6ACD46A');
        $this->addSql('ALTER TABLE plg_association_booking_revision DROP FOREIGN KEY FK_F8CD03943301C60');
        $this->addSql('ALTER TABLE plg_association_books_export DROP FOREIGN KEY FK_77DA7FA032C8A3DE');
        $this->addSql('ALTER TABLE plg_association_cash_count DROP FOREIGN KEY FK_37AB45E99B6B5FBA');
        $this->addSql('ALTER TABLE plg_association_cash_count DROP FOREIGN KEY FK_37AB45E948C6C17F');
        $this->addSql('ALTER TABLE plg_association_category DROP FOREIGN KEY FK_E826839232C8A3DE');
        $this->addSql('ALTER TABLE plg_association_closing DROP FOREIGN KEY FK_31B994B632C8A3DE');
        $this->addSql('ALTER TABLE plg_association_money_account DROP FOREIGN KEY FK_31AE44A032C8A3DE');
        $this->addSql('ALTER TABLE plg_association_money_account DROP FOREIGN KEY FK_31AE44A071F7E88B');
        $this->addSql('ALTER TABLE plg_association_report DROP FOREIGN KEY FK_54F8B59D32C8A3DE');
        $this->addSql('ALTER TABLE plg_association_report DROP FOREIGN KEY FK_54F8B59DCA2E7D4C');
        $this->addSql('ALTER TABLE plg_association_reserve DROP FOREIGN KEY FK_7B1B952032C8A3DE');
        $this->addSql('ALTER TABLE plg_association_reserve_movement DROP FOREIGN KEY FK_3BB0DD975913AEBF');
        $this->addSql('ALTER TABLE plg_association_reserve_movement DROP FOREIGN KEY FK_3BB0DD9712A1C43A');
        $this->addSql('ALTER TABLE plg_association_retention_hold DROP FOREIGN KEY FK_4FEA8D1B32C8A3DE');
        $this->addSql('ALTER TABLE plg_association_voucher DROP FOREIGN KEY FK_7769DADA3301C60');
        $this->addSql('DROP TABLE plg_association_allowance');
        $this->addSql('DROP TABLE plg_association_allowance_declaration');
        $this->addSql('DROP TABLE plg_association_audit_confirmation');
        $this->addSql('DROP TABLE plg_association_booking');
        $this->addSql('DROP TABLE plg_association_booking_revision');
        $this->addSql('DROP TABLE plg_association_books_export');
        $this->addSql('DROP TABLE plg_association_cash_count');
        $this->addSql('DROP TABLE plg_association_category');
        $this->addSql('DROP TABLE plg_association_closing');
        $this->addSql('DROP TABLE plg_association_legal_value');
        $this->addSql('DROP TABLE plg_association_money_account');
        $this->addSql('DROP TABLE plg_association_report');
        $this->addSql('DROP TABLE plg_association_reserve');
        $this->addSql('DROP TABLE plg_association_reserve_movement');
        $this->addSql('DROP TABLE plg_association_retention_hold');
        $this->addSql('DROP TABLE plg_association_voucher');
        $this->addSql('ALTER TABLE plg_association_office DROP audits');
        $this->addSql(
            'ALTER TABLE plg_association_organization DROP books_closed_through, DROP datev_consultant, DROP datev_client, DROP datev_account_length',
        );
    }
}
