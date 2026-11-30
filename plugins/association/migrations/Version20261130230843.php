<?php declare(strict_types=1);

namespace PluginAssociationMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130230843 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Association register import - the import log and the batch link on each member';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE plg_association_register_import (id INT AUTO_INCREMENT NOT NULL, imported_at DATETIME NOT NULL, importer_name VARCHAR(191) NOT NULL, profile VARCHAR(32) NOT NULL, file_name VARCHAR(191) NOT NULL, checksum VARCHAR(64) NOT NULL, created_count INT NOT NULL, skipped_count INT NOT NULL, pseudonymised_count INT NOT NULL, created_type_ids JSON NOT NULL, undone_at DATETIME DEFAULT NULL, organization_id INT NOT NULL, importer_id INT DEFAULT NULL, INDEX idx_association_register_import_at (organization_id, imported_at), INDEX IDX_651C291F32C8A3DE (organization_id), INDEX IDX_651C291F7FCFE58E (importer_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'ALTER TABLE plg_association_register_import ADD CONSTRAINT FK_651C291F32C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_register_import ADD CONSTRAINT FK_651C291F7FCFE58E FOREIGN KEY (importer_id) REFERENCES `user` (id) ON DELETE SET NULL',
        );
        $this->addSql('ALTER TABLE plg_association_member ADD register_import_id INT DEFAULT NULL');
        $this->addSql(
            'ALTER TABLE plg_association_member ADD CONSTRAINT FK_E03338613E50766E FOREIGN KEY (register_import_id) REFERENCES plg_association_register_import (id) ON DELETE SET NULL',
        );
        $this->addSql('CREATE INDEX IDX_E03338613E50766E ON plg_association_member (register_import_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plg_association_member DROP FOREIGN KEY FK_E03338613E50766E');
        $this->addSql('DROP INDEX IDX_E03338613E50766E ON plg_association_member');
        $this->addSql('ALTER TABLE plg_association_member DROP register_import_id');
        $this->addSql('ALTER TABLE plg_association_register_import DROP FOREIGN KEY FK_651C291F32C8A3DE');
        $this->addSql('ALTER TABLE plg_association_register_import DROP FOREIGN KEY FK_651C291F7FCFE58E');
        $this->addSql('DROP TABLE plg_association_register_import');
    }
}
