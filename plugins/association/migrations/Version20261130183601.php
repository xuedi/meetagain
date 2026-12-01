<?php declare(strict_types=1);

namespace PluginAssociationMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130183601 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Association account linking - claims by members and invitations from the register';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE plg_association_claim (id INT AUTO_INCREMENT NOT NULL, first_name VARCHAR(191) NOT NULL, last_name VARCHAR(191) NOT NULL, member_number INT DEFAULT NULL, note LONGTEXT DEFAULT NULL, state VARCHAR(16) NOT NULL, created_at DATETIME NOT NULL, decided_at DATETIME DEFAULT NULL, expires_at DATETIME NOT NULL, organization_id INT NOT NULL, user_id INT NOT NULL, UNIQUE INDEX uniq_association_claim_user (organization_id, user_id), INDEX IDX_CFB6562832C8A3DE (organization_id), INDEX IDX_CFB65628A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_invitation (id INT AUTO_INCREMENT NOT NULL, token_hash VARCHAR(64) NOT NULL, sent_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, member_id INT NOT NULL, sent_by_id INT DEFAULT NULL, UNIQUE INDEX uniq_association_invitation_member (member_id), UNIQUE INDEX uniq_association_invitation_token (token_hash), INDEX IDX_7051FB05A45BB98C (sent_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'ALTER TABLE plg_association_claim ADD CONSTRAINT FK_CFB6562832C8A3DE FOREIGN KEY (organization_id) REFERENCES plg_association_organization (id) ON DELETE CASCADE',
        );
        $this->addSql('ALTER TABLE plg_association_claim ADD CONSTRAINT FK_CFB65628A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql(
            'ALTER TABLE plg_association_invitation ADD CONSTRAINT FK_7051FB057597D3FE FOREIGN KEY (member_id) REFERENCES plg_association_member (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_invitation ADD CONSTRAINT FK_7051FB05A45BB98C FOREIGN KEY (sent_by_id) REFERENCES `user` (id) ON DELETE SET NULL',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plg_association_claim DROP FOREIGN KEY FK_CFB6562832C8A3DE');
        $this->addSql('ALTER TABLE plg_association_claim DROP FOREIGN KEY FK_CFB65628A76ED395');
        $this->addSql('ALTER TABLE plg_association_invitation DROP FOREIGN KEY FK_7051FB057597D3FE');
        $this->addSql('ALTER TABLE plg_association_invitation DROP FOREIGN KEY FK_7051FB05A45BB98C');
        $this->addSql('DROP TABLE plg_association_claim');
        $this->addSql('DROP TABLE plg_association_invitation');
    }
}
