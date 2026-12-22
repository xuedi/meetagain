<?php declare(strict_types=1);

namespace ModuleAcknowledgementMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Acknowledgement module - watched pages, their approved versions and the members who answered them';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE mod_acknowledgement_page (
            id INT AUTO_INCREMENT NOT NULL,
            cms_id INT NOT NULL,
            added_by_user_id INT NOT NULL,
            added_at DATETIME NOT NULL,
            edited_at DATETIME DEFAULT NULL,
            UNIQUE INDEX uniq_acknowledgement_page_cms (cms_id),
            PRIMARY KEY (id)
        ) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE mod_acknowledgement_version (
            id INT AUTO_INCREMENT NOT NULL,
            page_id INT NOT NULL,
            number INT NOT NULL,
            checksum VARCHAR(64) NOT NULL,
            titles JSON NOT NULL,
            locale_checksums JSON NOT NULL,
            consent_required TINYINT NOT NULL,
            show_diff TINYINT NOT NULL,
            approved_at DATETIME NOT NULL,
            approved_by_user_id INT NOT NULL,
            INDEX IDX_651DAF8EC4663E4 (page_id),
            UNIQUE INDEX uniq_acknowledgement_version_number (page_id, number),
            PRIMARY KEY (id)
        ) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE mod_acknowledgement_block (
            id INT AUTO_INCREMENT NOT NULL,
            version_id INT NOT NULL,
            locale VARCHAR(2) NOT NULL,
            position INT NOT NULL,
            type VARCHAR(32) NOT NULL,
            payload JSON NOT NULL,
            plain_text MEDIUMTEXT NOT NULL,
            checksum VARCHAR(64) NOT NULL,
            INDEX IDX_2C792FFC4BBC2705 (version_id),
            UNIQUE INDEX uniq_acknowledgement_block_position (version_id, locale, position),
            PRIMARY KEY (id)
        ) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE mod_acknowledgement_record (
            id INT AUTO_INCREMENT NOT NULL,
            version_id INT NOT NULL,
            user_id INT NOT NULL,
            outcome VARCHAR(16) NOT NULL,
            locale VARCHAR(2) NOT NULL,
            locale_checksum VARCHAR(64) NOT NULL,
            recorded_at DATETIME NOT NULL,
            INDEX IDX_FAF002FA4BBC2705 (version_id),
            INDEX idx_acknowledgement_record_user (user_id),
            UNIQUE INDEX uniq_acknowledgement_record_member (version_id, user_id),
            PRIMARY KEY (id)
        ) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql(
            'ALTER TABLE mod_acknowledgement_version ADD CONSTRAINT FK_651DAF8EC4663E4 FOREIGN KEY (page_id) REFERENCES mod_acknowledgement_page (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE mod_acknowledgement_block ADD CONSTRAINT FK_2C792FFC4BBC2705 FOREIGN KEY (version_id) REFERENCES mod_acknowledgement_version (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE mod_acknowledgement_record ADD CONSTRAINT FK_FAF002FA4BBC2705 FOREIGN KEY (version_id) REFERENCES mod_acknowledgement_version (id) ON DELETE CASCADE',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE mod_acknowledgement_record');
        $this->addSql('DROP TABLE mod_acknowledgement_block');
        $this->addSql('DROP TABLE mod_acknowledgement_version');
        $this->addSql('DROP TABLE mod_acknowledgement_page');
    }
}
