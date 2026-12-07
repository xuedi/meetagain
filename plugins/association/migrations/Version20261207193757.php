<?php declare(strict_types=1);

namespace PluginAssociationMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207193757 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Association money in - dues schedules, fee runs, charges and allocations, SEPA mandates, collections and debits, notices, bank statements, donors, donations, receipts, exemption notices, finance access and encrypted birth dates';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE plg_association_allocation (id INT AUTO_INCREMENT NOT NULL, amount INT NOT NULL, booked_on DATE NOT NULL, source VARCHAR(16) NOT NULL, return_reason VARCHAR(4) DEFAULT NULL, note VARCHAR(191) DEFAULT NULL, created_at DATETIME NOT NULL, charge_id INT NOT NULL, entry_id INT DEFAULT NULL, debit_id INT DEFAULT NULL, INDEX IDX_DD08B98D55284914 (charge_id), INDEX IDX_DD08B98DBA364942 (entry_id), INDEX IDX_DD08B98D444E82EE (debit_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_bank_entry (id INT AUTO_INCREMENT NOT NULL, fingerprint VARCHAR(64) NOT NULL, bank_reference VARCHAR(64) DEFAULT NULL, booked_on DATE NOT NULL, value_on DATE DEFAULT NULL, amount INT NOT NULL, currency VARCHAR(3) NOT NULL, counterparty_name VARCHAR(140) DEFAULT NULL, counterparty_iban LONGTEXT DEFAULT NULL, remittance LONGTEXT DEFAULT NULL, end_to_end_id VARCHAR(35) DEFAULT NULL, mandate_reference VARCHAR(35) DEFAULT NULL, return_reason VARCHAR(4) DEFAULT NULL, reversal TINYINT DEFAULT 0 NOT NULL, assignment VARCHAR(16) DEFAULT NULL, suggested_charges JSON DEFAULT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, statement_id INT DEFAULT NULL, suggested_payer_id INT DEFAULT NULL, INDEX idx_association_bank_entry_end_to_end (end_to_end_id), UNIQUE INDEX uniq_association_bank_entry_fingerprint (organization_id, fingerprint), INDEX IDX_A0C7C9A232C8A3DE (organization_id), INDEX IDX_A0C7C9A2849CB65B (statement_id), INDEX IDX_A0C7C9A21158C601 (suggested_payer_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_bank_statement (id INT AUTO_INCREMENT NOT NULL, account VARCHAR(34) NOT NULL, format VARCHAR(32) NOT NULL, from_on DATE DEFAULT NULL, to_on DATE DEFAULT NULL, checksum VARCHAR(64) NOT NULL, entry_count INT DEFAULT 0 NOT NULL, new_count INT DEFAULT 0 NOT NULL, duplicate_count INT DEFAULT 0 NOT NULL, refused_count INT DEFAULT 0 NOT NULL, imported_by VARCHAR(191) NOT NULL, imported_at DATETIME NOT NULL, organization_id INT NOT NULL, UNIQUE INDEX uniq_association_bank_statement_checksum (organization_id, checksum), INDEX IDX_557DA8CA32C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_charge (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(16) NOT NULL, reference VARCHAR(35) NOT NULL, description VARCHAR(140) NOT NULL, amount INT NOT NULL, currency VARCHAR(3) NOT NULL, period_start DATE DEFAULT NULL, period_end DATE DEFAULT NULL, due_on DATE NOT NULL, method VARCHAR(16) NOT NULL, note VARCHAR(191) DEFAULT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, member_id INT NOT NULL, payer_id INT NOT NULL, run_id INT DEFAULT NULL, corrects_id INT DEFAULT NULL, UNIQUE INDEX uniq_association_charge_reference (organization_id, reference), INDEX IDX_C5BC662D32C8A3DE (organization_id), INDEX IDX_C5BC662D7597D3FE (member_id), INDEX IDX_C5BC662DC17AD9A9 (payer_id), INDEX IDX_C5BC662D84E3FEC4 (run_id), INDEX IDX_C5BC662D94B287F (corrects_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_collection (id INT AUTO_INCREMENT NOT NULL, due_on DATE NOT NULL, message_id VARCHAR(35) DEFAULT NULL, file LONGTEXT DEFAULT NULL, checksum VARCHAR(64) DEFAULT NULL, exported_at DATETIME DEFAULT NULL, exported_by VARCHAR(191) DEFAULT NULL, booked_on DATE DEFAULT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, INDEX IDX_7D01FF9532C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_debit (id INT AUTO_INCREMENT NOT NULL, amount INT NOT NULL, end_to_end_id VARCHAR(35) NOT NULL, sequence VARCHAR(4) DEFAULT NULL, settled_on DATE DEFAULT NULL, returned_on DATE DEFAULT NULL, return_reason VARCHAR(4) DEFAULT NULL, created_at DATETIME NOT NULL, collection_id INT NOT NULL, payer_id INT NOT NULL, mandate_id INT NOT NULL, notice_id INT DEFAULT NULL, INDEX idx_association_debit_end_to_end (end_to_end_id), UNIQUE INDEX uniq_association_debit_payer (collection_id, payer_id), INDEX IDX_66B3D32B514956FD (collection_id), INDEX IDX_66B3D32BC17AD9A9 (payer_id), INDEX IDX_66B3D32B6C1129CD (mandate_id), INDEX IDX_66B3D32B7D540AB (notice_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_debit_charge (debit_id INT NOT NULL, charge_id INT NOT NULL, INDEX IDX_BC629A4B444E82EE (debit_id), INDEX IDX_BC629A4B55284914 (charge_id), PRIMARY KEY (debit_id, charge_id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_donation (id INT AUTO_INCREMENT NOT NULL, received_on DATE NOT NULL, kind VARCHAR(16) NOT NULL, amount INT NOT NULL, description LONGTEXT DEFAULT NULL, origin VARCHAR(16) DEFAULT NULL, valuation LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, member_id INT DEFAULT NULL, donor_id INT DEFAULT NULL, entry_id INT DEFAULT NULL, receipt_id INT DEFAULT NULL, INDEX IDX_DF8F1BF332C8A3DE (organization_id), INDEX IDX_DF8F1BF37597D3FE (member_id), INDEX IDX_DF8F1BF33DD7B7A7 (donor_id), INDEX IDX_DF8F1BF3BA364942 (entry_id), INDEX IDX_DF8F1BF32B5CA896 (receipt_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_donor (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(191) NOT NULL, street VARCHAR(191) DEFAULT NULL, postal_code VARCHAR(32) DEFAULT NULL, city VARCHAR(191) DEFAULT NULL, email VARCHAR(191) DEFAULT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, INDEX IDX_BF2DC89832C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_dues_rate (id INT AUTO_INCREMENT NOT NULL, age_from SMALLINT DEFAULT NULL, age_to SMALLINT DEFAULT NULL, amount INT NOT NULL, position INT DEFAULT 0 NOT NULL, schedule_id INT NOT NULL, membership_type_id INT NOT NULL, INDEX IDX_E1699534A40BC2D5 (schedule_id), INDEX IDX_E16995344CE11AC2 (membership_type_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_dues_run (id INT AUTO_INCREMENT NOT NULL, period_start DATE NOT NULL, period_end DATE NOT NULL, due_on DATE NOT NULL, exclusions JSON NOT NULL, issued_at DATETIME DEFAULT NULL, issued_by VARCHAR(191) DEFAULT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, schedule_id INT NOT NULL, UNIQUE INDEX uniq_association_dues_run_period (schedule_id, period_start), INDEX IDX_BBAB722732C8A3DE (organization_id), INDEX IDX_BBAB7227A40BC2D5 (schedule_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_dues_schedule (id INT AUTO_INCREMENT NOT NULL, label VARCHAR(191) NOT NULL, valid_from DATE NOT NULL, period VARCHAR(16) NOT NULL, pro_rata VARCHAR(16) NOT NULL, age_reference VARCHAR(16) NOT NULL, admission_fee INT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, resolution_id INT DEFAULT NULL, INDEX IDX_FB28603532C8A3DE (organization_id), INDEX IDX_FB28603512A1C43A (resolution_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_exemption_notice (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(16) NOT NULL, issued_on DATE NOT NULL, tax_office VARCHAR(191) NOT NULL, tax_number VARCHAR(64) NOT NULL, assessment_period VARCHAR(191) DEFAULT NULL, purposes LONGTEXT NOT NULL, correction_reason VARCHAR(191) DEFAULT NULL, recorded_by VARCHAR(191) NOT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, INDEX IDX_A4E7D0A232C8A3DE (organization_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_mandate (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(35) NOT NULL, signed_on DATE NOT NULL, holder VARCHAR(70) NOT NULL, iban LONGTEXT DEFAULT NULL, bic VARCHAR(11) DEFAULT NULL, channel VARCHAR(8) NOT NULL, first_used_on DATE DEFAULT NULL, last_used_on DATE DEFAULT NULL, revoked_on DATE DEFAULT NULL, revoke_reason VARCHAR(191) DEFAULT NULL, unusable_on DATE DEFAULT NULL, unusable_reason VARCHAR(4) DEFAULT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, payer_id INT NOT NULL, register_import_id INT DEFAULT NULL, UNIQUE INDEX uniq_association_mandate_reference (organization_id, reference), INDEX IDX_7D8670EC32C8A3DE (organization_id), INDEX IDX_7D8670ECC17AD9A9 (payer_id), INDEX IDX_7D8670EC3E50766E (register_import_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_notice (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(16) NOT NULL, level SMALLINT DEFAULT 0 NOT NULL, amount INT NOT NULL, due_on DATE NOT NULL, channel VARCHAR(16) NOT NULL, sent_on DATE DEFAULT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, payer_id INT NOT NULL, run_id INT DEFAULT NULL, INDEX IDX_D8DA87DB32C8A3DE (organization_id), INDEX IDX_D8DA87DBC17AD9A9 (payer_id), INDEX IDX_D8DA87DB84E3FEC4 (run_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_notice_charge (notice_id INT NOT NULL, charge_id INT NOT NULL, INDEX IDX_268CC6E67D540AB (notice_id), INDEX IDX_268CC6E655284914 (charge_id), PRIMARY KEY (notice_id, charge_id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_receipt (id INT AUTO_INCREMENT NOT NULL, year SMALLINT NOT NULL, sequence INT NOT NULL, kind VARCHAR(16) NOT NULL, total INT NOT NULL, issued_on DATE NOT NULL, issued_by VARCHAR(191) NOT NULL, body LONGTEXT NOT NULL, checksum VARCHAR(64) NOT NULL, template_version VARCHAR(32) NOT NULL, rulebook_version VARCHAR(32) NOT NULL, exemption JSON NOT NULL, cancelled_on DATE DEFAULT NULL, cancel_reason VARCHAR(191) DEFAULT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, member_id INT DEFAULT NULL, donor_id INT DEFAULT NULL, replaces_id INT DEFAULT NULL, UNIQUE INDEX uniq_association_receipt_number (organization_id, year, sequence), INDEX IDX_3762C94732C8A3DE (organization_id), INDEX IDX_3762C9477597D3FE (member_id), INDEX IDX_3762C9473DD7B7A7 (donor_id), INDEX IDX_3762C9479F193203 (replaces_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'ALTER TABLE plg_association_allocation ADD CONSTRAINT FK_DD08B98D55284914 FOREIGN KEY (charge_id) REFERENCES plg_association_charge (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_allocation ADD CONSTRAINT FK_DD08B98DBA364942 FOREIGN KEY (entry_id) REFERENCES plg_association_bank_entry (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_allocation ADD CONSTRAINT FK_DD08B98D444E82EE FOREIGN KEY (debit_id) REFERENCES plg_association_debit (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_bank_entry ADD CONSTRAINT FK_A0C7C9A232C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_bank_entry ADD CONSTRAINT FK_A0C7C9A2849CB65B FOREIGN KEY (statement_id) REFERENCES plg_association_bank_statement (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_bank_entry ADD CONSTRAINT FK_A0C7C9A21158C601 FOREIGN KEY (suggested_payer_id) REFERENCES plg_association_member (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_bank_statement ADD CONSTRAINT FK_557DA8CA32C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_charge ADD CONSTRAINT FK_C5BC662D32C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_charge ADD CONSTRAINT FK_C5BC662D7597D3FE FOREIGN KEY (member_id) REFERENCES plg_association_member (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_charge ADD CONSTRAINT FK_C5BC662DC17AD9A9 FOREIGN KEY (payer_id) REFERENCES plg_association_member (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_charge ADD CONSTRAINT FK_C5BC662D84E3FEC4 FOREIGN KEY (run_id) REFERENCES plg_association_dues_run (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_charge ADD CONSTRAINT FK_C5BC662D94B287F FOREIGN KEY (corrects_id) REFERENCES plg_association_charge (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_collection ADD CONSTRAINT FK_7D01FF9532C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_debit ADD CONSTRAINT FK_66B3D32B514956FD FOREIGN KEY (collection_id) REFERENCES plg_association_collection (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_debit ADD CONSTRAINT FK_66B3D32BC17AD9A9 FOREIGN KEY (payer_id) REFERENCES plg_association_member (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_debit ADD CONSTRAINT FK_66B3D32B6C1129CD FOREIGN KEY (mandate_id) REFERENCES plg_association_mandate (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_debit ADD CONSTRAINT FK_66B3D32B7D540AB FOREIGN KEY (notice_id) REFERENCES plg_association_notice (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_debit_charge ADD CONSTRAINT FK_BC629A4B444E82EE FOREIGN KEY (debit_id) REFERENCES plg_association_debit (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_debit_charge ADD CONSTRAINT FK_BC629A4B55284914 FOREIGN KEY (charge_id) REFERENCES plg_association_charge (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_donation ADD CONSTRAINT FK_DF8F1BF332C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_donation ADD CONSTRAINT FK_DF8F1BF37597D3FE FOREIGN KEY (member_id) REFERENCES plg_association_member (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_donation ADD CONSTRAINT FK_DF8F1BF33DD7B7A7 FOREIGN KEY (donor_id) REFERENCES plg_association_donor (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_donation ADD CONSTRAINT FK_DF8F1BF3BA364942 FOREIGN KEY (entry_id) REFERENCES plg_association_bank_entry (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_donation ADD CONSTRAINT FK_DF8F1BF32B5CA896 FOREIGN KEY (receipt_id) REFERENCES plg_association_receipt (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_donor ADD CONSTRAINT FK_BF2DC89832C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_dues_rate ADD CONSTRAINT FK_E1699534A40BC2D5 FOREIGN KEY (schedule_id) REFERENCES plg_association_dues_schedule (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_dues_rate ADD CONSTRAINT FK_E16995344CE11AC2 FOREIGN KEY (membership_type_id) REFERENCES plg_association_membership_type (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_dues_run ADD CONSTRAINT FK_BBAB722732C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_dues_run ADD CONSTRAINT FK_BBAB7227A40BC2D5 FOREIGN KEY (schedule_id) REFERENCES plg_association_dues_schedule (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_dues_schedule ADD CONSTRAINT FK_FB28603532C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_dues_schedule ADD CONSTRAINT FK_FB28603512A1C43A FOREIGN KEY (resolution_id) REFERENCES plg_association_resolution (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_exemption_notice ADD CONSTRAINT FK_A4E7D0A232C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_mandate ADD CONSTRAINT FK_7D8670EC32C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_mandate ADD CONSTRAINT FK_7D8670ECC17AD9A9 FOREIGN KEY (payer_id) REFERENCES plg_association_member (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_mandate ADD CONSTRAINT FK_7D8670EC3E50766E FOREIGN KEY (register_import_id) REFERENCES plg_association_register_import (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_notice ADD CONSTRAINT FK_D8DA87DB32C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_notice ADD CONSTRAINT FK_D8DA87DBC17AD9A9 FOREIGN KEY (payer_id) REFERENCES plg_association_member (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_notice ADD CONSTRAINT FK_D8DA87DB84E3FEC4 FOREIGN KEY (run_id) REFERENCES plg_association_dues_run (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_notice_charge ADD CONSTRAINT FK_268CC6E67D540AB FOREIGN KEY (notice_id) REFERENCES plg_association_notice (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_notice_charge ADD CONSTRAINT FK_268CC6E655284914 FOREIGN KEY (charge_id) REFERENCES plg_association_charge (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_receipt ADD CONSTRAINT FK_3762C94732C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_receipt ADD CONSTRAINT FK_3762C9477597D3FE FOREIGN KEY (member_id) REFERENCES plg_association_member (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_receipt ADD CONSTRAINT FK_3762C9473DD7B7A7 FOREIGN KEY (donor_id) REFERENCES plg_association_donor (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_receipt ADD CONSTRAINT FK_3762C9479F193203 FOREIGN KEY (replaces_id) REFERENCES plg_association_receipt (id) ON DELETE SET NULL',
        );
        $this->addSql('ALTER TABLE plg_association_member ADD birth_date LONGTEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE plg_association_office ADD finance_access VARCHAR(16) DEFAULT \'none\' NOT NULL');
        $this->addSql(
            'ALTER TABLE plg_association_organization ADD postal_address LONGTEXT DEFAULT NULL, ADD currency VARCHAR(3) DEFAULT \'EUR\' NOT NULL, ADD creditor_id VARCHAR(35) DEFAULT NULL, ADD creditor_name VARCHAR(70) DEFAULT NULL, ADD iban VARCHAR(34) DEFAULT NULL, ADD bic VARCHAR(11) DEFAULT NULL, ADD reference_prefix VARCHAR(12) DEFAULT \'M\' NOT NULL, ADD pre_notification_days SMALLINT DEFAULT 14 NOT NULL, ADD online_mandates TINYINT DEFAULT 0 NOT NULL, ADD dunning_levels SMALLINT DEFAULT 3 NOT NULL, ADD dunning_days SMALLINT DEFAULT 14 NOT NULL, ADD dunning_fees JSON DEFAULT NULL, ADD machine_receipts_notified_on DATE DEFAULT NULL',
        );
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE plg_association_allocation DROP FOREIGN KEY FK_DD08B98D55284914');
        $this->addSql('ALTER TABLE plg_association_allocation DROP FOREIGN KEY FK_DD08B98DBA364942');
        $this->addSql('ALTER TABLE plg_association_allocation DROP FOREIGN KEY FK_DD08B98D444E82EE');
        $this->addSql('ALTER TABLE plg_association_bank_entry DROP FOREIGN KEY FK_A0C7C9A232C8A3DE');
        $this->addSql('ALTER TABLE plg_association_bank_entry DROP FOREIGN KEY FK_A0C7C9A2849CB65B');
        $this->addSql('ALTER TABLE plg_association_bank_entry DROP FOREIGN KEY FK_A0C7C9A21158C601');
        $this->addSql('ALTER TABLE plg_association_bank_statement DROP FOREIGN KEY FK_557DA8CA32C8A3DE');
        $this->addSql('ALTER TABLE plg_association_charge DROP FOREIGN KEY FK_C5BC662D32C8A3DE');
        $this->addSql('ALTER TABLE plg_association_charge DROP FOREIGN KEY FK_C5BC662D7597D3FE');
        $this->addSql('ALTER TABLE plg_association_charge DROP FOREIGN KEY FK_C5BC662DC17AD9A9');
        $this->addSql('ALTER TABLE plg_association_charge DROP FOREIGN KEY FK_C5BC662D84E3FEC4');
        $this->addSql('ALTER TABLE plg_association_charge DROP FOREIGN KEY FK_C5BC662D94B287F');
        $this->addSql('ALTER TABLE plg_association_collection DROP FOREIGN KEY FK_7D01FF9532C8A3DE');
        $this->addSql('ALTER TABLE plg_association_debit DROP FOREIGN KEY FK_66B3D32B514956FD');
        $this->addSql('ALTER TABLE plg_association_debit DROP FOREIGN KEY FK_66B3D32BC17AD9A9');
        $this->addSql('ALTER TABLE plg_association_debit DROP FOREIGN KEY FK_66B3D32B6C1129CD');
        $this->addSql('ALTER TABLE plg_association_debit DROP FOREIGN KEY FK_66B3D32B7D540AB');
        $this->addSql('ALTER TABLE plg_association_debit_charge DROP FOREIGN KEY FK_BC629A4B444E82EE');
        $this->addSql('ALTER TABLE plg_association_debit_charge DROP FOREIGN KEY FK_BC629A4B55284914');
        $this->addSql('ALTER TABLE plg_association_donation DROP FOREIGN KEY FK_DF8F1BF332C8A3DE');
        $this->addSql('ALTER TABLE plg_association_donation DROP FOREIGN KEY FK_DF8F1BF37597D3FE');
        $this->addSql('ALTER TABLE plg_association_donation DROP FOREIGN KEY FK_DF8F1BF33DD7B7A7');
        $this->addSql('ALTER TABLE plg_association_donation DROP FOREIGN KEY FK_DF8F1BF3BA364942');
        $this->addSql('ALTER TABLE plg_association_donation DROP FOREIGN KEY FK_DF8F1BF32B5CA896');
        $this->addSql('ALTER TABLE plg_association_donor DROP FOREIGN KEY FK_BF2DC89832C8A3DE');
        $this->addSql('ALTER TABLE plg_association_dues_rate DROP FOREIGN KEY FK_E1699534A40BC2D5');
        $this->addSql('ALTER TABLE plg_association_dues_rate DROP FOREIGN KEY FK_E16995344CE11AC2');
        $this->addSql('ALTER TABLE plg_association_dues_run DROP FOREIGN KEY FK_BBAB722732C8A3DE');
        $this->addSql('ALTER TABLE plg_association_dues_run DROP FOREIGN KEY FK_BBAB7227A40BC2D5');
        $this->addSql('ALTER TABLE plg_association_dues_schedule DROP FOREIGN KEY FK_FB28603532C8A3DE');
        $this->addSql('ALTER TABLE plg_association_dues_schedule DROP FOREIGN KEY FK_FB28603512A1C43A');
        $this->addSql('ALTER TABLE plg_association_exemption_notice DROP FOREIGN KEY FK_A4E7D0A232C8A3DE');
        $this->addSql('ALTER TABLE plg_association_mandate DROP FOREIGN KEY FK_7D8670EC32C8A3DE');
        $this->addSql('ALTER TABLE plg_association_mandate DROP FOREIGN KEY FK_7D8670ECC17AD9A9');
        $this->addSql('ALTER TABLE plg_association_mandate DROP FOREIGN KEY FK_7D8670EC3E50766E');
        $this->addSql('ALTER TABLE plg_association_notice DROP FOREIGN KEY FK_D8DA87DB32C8A3DE');
        $this->addSql('ALTER TABLE plg_association_notice DROP FOREIGN KEY FK_D8DA87DBC17AD9A9');
        $this->addSql('ALTER TABLE plg_association_notice DROP FOREIGN KEY FK_D8DA87DB84E3FEC4');
        $this->addSql('ALTER TABLE plg_association_notice_charge DROP FOREIGN KEY FK_268CC6E67D540AB');
        $this->addSql('ALTER TABLE plg_association_notice_charge DROP FOREIGN KEY FK_268CC6E655284914');
        $this->addSql('ALTER TABLE plg_association_receipt DROP FOREIGN KEY FK_3762C94732C8A3DE');
        $this->addSql('ALTER TABLE plg_association_receipt DROP FOREIGN KEY FK_3762C9477597D3FE');
        $this->addSql('ALTER TABLE plg_association_receipt DROP FOREIGN KEY FK_3762C9473DD7B7A7');
        $this->addSql('ALTER TABLE plg_association_receipt DROP FOREIGN KEY FK_3762C9479F193203');
        $this->addSql('DROP TABLE plg_association_allocation');
        $this->addSql('DROP TABLE plg_association_bank_entry');
        $this->addSql('DROP TABLE plg_association_bank_statement');
        $this->addSql('DROP TABLE plg_association_charge');
        $this->addSql('DROP TABLE plg_association_collection');
        $this->addSql('DROP TABLE plg_association_debit');
        $this->addSql('DROP TABLE plg_association_debit_charge');
        $this->addSql('DROP TABLE plg_association_donation');
        $this->addSql('DROP TABLE plg_association_donor');
        $this->addSql('DROP TABLE plg_association_dues_rate');
        $this->addSql('DROP TABLE plg_association_dues_run');
        $this->addSql('DROP TABLE plg_association_dues_schedule');
        $this->addSql('DROP TABLE plg_association_exemption_notice');
        $this->addSql('DROP TABLE plg_association_mandate');
        $this->addSql('DROP TABLE plg_association_notice');
        $this->addSql('DROP TABLE plg_association_notice_charge');
        $this->addSql('DROP TABLE plg_association_receipt');
        $this->addSql('ALTER TABLE plg_association_member DROP birth_date');
        $this->addSql('ALTER TABLE plg_association_office DROP finance_access');
        $this->addSql(
            'ALTER TABLE plg_association_organization DROP postal_address, DROP currency, DROP creditor_id, DROP creditor_name, DROP iban, DROP bic, DROP reference_prefix, DROP pre_notification_days, DROP online_mandates, DROP dunning_levels, DROP dunning_days, DROP dunning_fees, DROP machine_receipts_notified_on',
        );
    }
}
