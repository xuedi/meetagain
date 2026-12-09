<?php declare(strict_types=1);

namespace PluginAssociationMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207134404 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Association motions - motions to the general assembly and the supplement flag on agenda items';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE plg_association_motion (id INT AUTO_INCREMENT NOT NULL, number INT NOT NULL, kind VARCHAR(24) NOT NULL, channel VARCHAR(16) NOT NULL, urgent TINYINT NOT NULL, title VARCHAR(191) NOT NULL, wording LONGTEXT NOT NULL, reasoning LONGTEXT DEFAULT NULL, received_at DATETIME NOT NULL, state VARCHAR(16) NOT NULL, decided_at DATETIME DEFAULT NULL, refusal_reason LONGTEXT DEFAULT NULL, organization_id INT NOT NULL, assembly_id INT DEFAULT NULL, member_id INT NOT NULL, entered_by_id INT DEFAULT NULL, decided_by_id INT DEFAULT NULL, agenda_item_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_652963F191AB301F (agenda_item_id), UNIQUE INDEX uniq_association_motion_number (organization_id, number), INDEX IDX_652963F132C8A3DE (organization_id), INDEX IDX_652963F1CA2E7D4C (assembly_id), INDEX IDX_652963F17597D3FE (member_id), INDEX IDX_652963F1C443EDD (entered_by_id), INDEX IDX_652963F1E26B496B (decided_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'ALTER TABLE plg_association_motion ADD CONSTRAINT FK_652963F132C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_motion ADD CONSTRAINT FK_652963F1CA2E7D4C FOREIGN KEY (assembly_id) REFERENCES plg_association_assembly (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_motion ADD CONSTRAINT FK_652963F17597D3FE FOREIGN KEY (member_id) REFERENCES plg_association_member (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_motion ADD CONSTRAINT FK_652963F1C443EDD FOREIGN KEY (entered_by_id) REFERENCES `user` (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_motion ADD CONSTRAINT FK_652963F1E26B496B FOREIGN KEY (decided_by_id) REFERENCES `user` (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_motion ADD CONSTRAINT FK_652963F191AB301F FOREIGN KEY (agenda_item_id) REFERENCES plg_association_agenda_item (id) ON DELETE SET NULL',
        );
        $this->addSql('ALTER TABLE plg_association_agenda_item ADD supplement TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plg_association_motion DROP FOREIGN KEY FK_652963F132C8A3DE');
        $this->addSql('ALTER TABLE plg_association_motion DROP FOREIGN KEY FK_652963F1CA2E7D4C');
        $this->addSql('ALTER TABLE plg_association_motion DROP FOREIGN KEY FK_652963F17597D3FE');
        $this->addSql('ALTER TABLE plg_association_motion DROP FOREIGN KEY FK_652963F1C443EDD');
        $this->addSql('ALTER TABLE plg_association_motion DROP FOREIGN KEY FK_652963F1E26B496B');
        $this->addSql('ALTER TABLE plg_association_motion DROP FOREIGN KEY FK_652963F191AB301F');
        $this->addSql('DROP TABLE plg_association_motion');
        $this->addSql('ALTER TABLE plg_association_agenda_item DROP supplement');
    }
}
