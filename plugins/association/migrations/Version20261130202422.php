<?php declare(strict_types=1);

namespace PluginAssociationMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130202422 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Association members area - board bulletins and the consent to be listed by name';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE plg_association_bulletin (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(32) NOT NULL, held_on DATE DEFAULT NULL, title VARCHAR(191) NOT NULL, body LONGTEXT NOT NULL, published_on DATE NOT NULL, created_at DATETIME NOT NULL, organization_id INT NOT NULL, created_by_id INT DEFAULT NULL, INDEX idx_association_bulletin_published (organization_id, published_on), INDEX IDX_C517131132C8A3DE (organization_id), INDEX IDX_C5171311B03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'ALTER TABLE plg_association_bulletin ADD CONSTRAINT FK_C517131132C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_bulletin ADD CONSTRAINT FK_C5171311B03A8386 FOREIGN KEY (created_by_id) REFERENCES `user` (id) ON DELETE SET NULL',
        );
        $this->addSql('ALTER TABLE plg_association_member ADD listing_consent_on DATE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plg_association_bulletin DROP FOREIGN KEY FK_C517131132C8A3DE');
        $this->addSql('ALTER TABLE plg_association_bulletin DROP FOREIGN KEY FK_C5171311B03A8386');
        $this->addSql('DROP TABLE plg_association_bulletin');
        $this->addSql('ALTER TABLE plg_association_member DROP listing_consent_on');
    }
}
