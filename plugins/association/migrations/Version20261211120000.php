<?php declare(strict_types=1);

namespace PluginAssociationMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Association contacts - rename plg_association_donor to plg_association_contact and donor_id to contact_id on donations and receipts';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plg_association_donation DROP FOREIGN KEY FK_DF8F1BF33DD7B7A7');
        $this->addSql('ALTER TABLE plg_association_receipt DROP FOREIGN KEY FK_3762C9473DD7B7A7');
        $this->addSql('ALTER TABLE plg_association_donor DROP FOREIGN KEY FK_BF2DC89832C8A3DE');
        $this->addSql('RENAME TABLE plg_association_donor TO plg_association_contact');
        $this->addSql('ALTER TABLE plg_association_contact RENAME INDEX IDX_BF2DC89832C8A3DE TO IDX_2899993A32C8A3DE');
        $this->addSql(
            'ALTER TABLE plg_association_contact ADD CONSTRAINT FK_2899993A32C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql('ALTER TABLE plg_association_donation CHANGE donor_id contact_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE plg_association_donation RENAME INDEX IDX_DF8F1BF33DD7B7A7 TO IDX_DF8F1BF3E7A1254A');
        $this->addSql(
            'ALTER TABLE plg_association_donation ADD CONSTRAINT FK_DF8F1BF3E7A1254A FOREIGN KEY (contact_id) REFERENCES plg_association_contact (id) ON DELETE RESTRICT',
        );
        $this->addSql('ALTER TABLE plg_association_receipt CHANGE donor_id contact_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE plg_association_receipt RENAME INDEX IDX_3762C9473DD7B7A7 TO IDX_3762C947E7A1254A');
        $this->addSql(
            'ALTER TABLE plg_association_receipt ADD CONSTRAINT FK_3762C947E7A1254A FOREIGN KEY (contact_id) REFERENCES plg_association_contact (id) ON DELETE RESTRICT',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plg_association_receipt DROP FOREIGN KEY FK_3762C947E7A1254A');
        $this->addSql('ALTER TABLE plg_association_donation DROP FOREIGN KEY FK_DF8F1BF3E7A1254A');
        $this->addSql('ALTER TABLE plg_association_contact DROP FOREIGN KEY FK_2899993A32C8A3DE');
        $this->addSql('ALTER TABLE plg_association_receipt RENAME INDEX IDX_3762C947E7A1254A TO IDX_3762C9473DD7B7A7');
        $this->addSql('ALTER TABLE plg_association_receipt CHANGE contact_id donor_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE plg_association_donation RENAME INDEX IDX_DF8F1BF3E7A1254A TO IDX_DF8F1BF33DD7B7A7');
        $this->addSql('ALTER TABLE plg_association_donation CHANGE contact_id donor_id INT DEFAULT NULL');
        $this->addSql('RENAME TABLE plg_association_contact TO plg_association_donor');
        $this->addSql('ALTER TABLE plg_association_donor RENAME INDEX IDX_2899993A32C8A3DE TO IDX_BF2DC89832C8A3DE');
        $this->addSql(
            'ALTER TABLE plg_association_donor ADD CONSTRAINT FK_BF2DC89832C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_donation ADD CONSTRAINT FK_DF8F1BF33DD7B7A7 FOREIGN KEY (donor_id) REFERENCES plg_association_donor (id) ON DELETE RESTRICT',
        );
        $this->addSql(
            'ALTER TABLE plg_association_receipt ADD CONSTRAINT FK_3762C9473DD7B7A7 FOREIGN KEY (donor_id) REFERENCES plg_association_donor (id) ON DELETE RESTRICT',
        );
    }
}
