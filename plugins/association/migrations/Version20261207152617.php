<?php declare(strict_types=1);

namespace PluginAssociationMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207152617 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Association resolutions - the held meeting, its frozen electorate, resolutions, casts, candidates and assents, and the voting right of membership types';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE plg_association_assent (id INT AUTO_INCREMENT NOT NULL, received_on DATE NOT NULL, recorded_at DATETIME NOT NULL, resolution_id INT NOT NULL, voter_id INT NOT NULL, UNIQUE INDEX uniq_association_assent_voter (resolution_id, voter_id), INDEX IDX_C74FD0EF12A1C43A (resolution_id), INDEX IDX_C74FD0EFEBB4B8AD (voter_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_candidate (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(191) NOT NULL, room_votes INT NOT NULL, online_votes INT NOT NULL, accepted_on DATE DEFAULT NULL, refused_on DATE DEFAULT NULL, elected TINYINT NOT NULL, resolution_id INT NOT NULL, member_id INT DEFAULT NULL, term_id INT DEFAULT NULL, INDEX IDX_3A3EE49012A1C43A (resolution_id), INDEX IDX_3A3EE4907597D3FE (member_id), INDEX IDX_3A3EE490E2C35FC (term_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_cast (id INT AUTO_INCREMENT NOT NULL, choice VARCHAR(8) DEFAULT NULL, weight INT NOT NULL, cast_at DATETIME NOT NULL, resolution_id INT NOT NULL, voter_id INT NOT NULL, candidate_id INT DEFAULT NULL, UNIQUE INDEX uniq_association_cast_voter (resolution_id, voter_id), INDEX IDX_10834E2412A1C43A (resolution_id), INDEX IDX_10834E24EBB4B8AD (voter_id), INDEX IDX_10834E2491BD8781 (candidate_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_meeting (id INT AUTO_INCREMENT NOT NULL, opened_at DATETIME NOT NULL, closed_at DATETIME DEFAULT NULL, chair_name VARCHAR(191) NOT NULL, minute_taker_name VARCHAR(191) DEFAULT NULL, electorate INT NOT NULL, bylaws_label VARCHAR(191) DEFAULT NULL, jurisdiction VARCHAR(8) NOT NULL, rulebook_version VARCHAR(32) NOT NULL, quorum_percent INT DEFAULT NULL, proxies_per_holder INT DEFAULT NULL, assembly_id INT NOT NULL, opened_by_id INT DEFAULT NULL, chair_id INT DEFAULT NULL, minute_taker_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_91EE9E3BCA2E7D4C (assembly_id), INDEX IDX_91EE9E3BAB159F5 (opened_by_id), INDEX IDX_91EE9E3B8CA3C745 (chair_id), INDEX IDX_91EE9E3BB946AF23 (minute_taker_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_resolution (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(24) NOT NULL, wording LONGTEXT NOT NULL, secret TINYINT NOT NULL, position INT NOT NULL, state VARCHAR(16) NOT NULL, outcome VARCHAR(16) DEFAULT NULL, majority VARCHAR(16) DEFAULT NULL, weight_present INT DEFAULT NULL, room_yes INT NOT NULL, room_no INT NOT NULL, room_abstain INT NOT NULL, online_yes INT NOT NULL, online_no INT NOT NULL, online_abstain INT NOT NULL, opened_at DATETIME DEFAULT NULL, closed_at DATETIME DEFAULT NULL, correction LONGTEXT DEFAULT NULL, round INT NOT NULL, meeting_id INT NOT NULL, agenda_item_id INT NOT NULL, office_id INT DEFAULT NULL, previous_id INT DEFAULT NULL, INDEX IDX_7C9F952D67433D9C (meeting_id), INDEX IDX_7C9F952D91AB301F (agenda_item_id), INDEX IDX_7C9F952DFFA0C224 (office_id), INDEX IDX_7C9F952D2DE62210 (previous_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_association_voter (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(191) NOT NULL, member_number INT NOT NULL, presence VARCHAR(8) NOT NULL, checked_in_at DATETIME DEFAULT NULL, checked_out_at DATETIME DEFAULT NULL, proxy_received_on DATE DEFAULT NULL, meeting_id INT NOT NULL, member_id INT DEFAULT NULL, proxy_holder_id INT DEFAULT NULL, UNIQUE INDEX uniq_association_voter_number (meeting_id, member_number), INDEX IDX_4E53C25667433D9C (meeting_id), INDEX IDX_4E53C2567597D3FE (member_id), INDEX IDX_4E53C25624DC910F (proxy_holder_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'ALTER TABLE plg_association_assent ADD CONSTRAINT FK_C74FD0EF12A1C43A FOREIGN KEY (resolution_id) REFERENCES plg_association_resolution (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_assent ADD CONSTRAINT FK_C74FD0EFEBB4B8AD FOREIGN KEY (voter_id) REFERENCES plg_association_voter (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_candidate ADD CONSTRAINT FK_3A3EE49012A1C43A FOREIGN KEY (resolution_id) REFERENCES plg_association_resolution (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_candidate ADD CONSTRAINT FK_3A3EE4907597D3FE FOREIGN KEY (member_id) REFERENCES plg_association_member (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_candidate ADD CONSTRAINT FK_3A3EE490E2C35FC FOREIGN KEY (term_id) REFERENCES plg_association_term (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_cast ADD CONSTRAINT FK_10834E2412A1C43A FOREIGN KEY (resolution_id) REFERENCES plg_association_resolution (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_cast ADD CONSTRAINT FK_10834E24EBB4B8AD FOREIGN KEY (voter_id) REFERENCES plg_association_voter (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_cast ADD CONSTRAINT FK_10834E2491BD8781 FOREIGN KEY (candidate_id) REFERENCES plg_association_candidate (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_meeting ADD CONSTRAINT FK_91EE9E3BCA2E7D4C FOREIGN KEY (assembly_id) REFERENCES plg_association_assembly (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_meeting ADD CONSTRAINT FK_91EE9E3BAB159F5 FOREIGN KEY (opened_by_id) REFERENCES `user` (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_meeting ADD CONSTRAINT FK_91EE9E3B8CA3C745 FOREIGN KEY (chair_id) REFERENCES plg_association_member (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_meeting ADD CONSTRAINT FK_91EE9E3BB946AF23 FOREIGN KEY (minute_taker_id) REFERENCES plg_association_member (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_resolution ADD CONSTRAINT FK_7C9F952D67433D9C FOREIGN KEY (meeting_id) REFERENCES plg_association_meeting (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_resolution ADD CONSTRAINT FK_7C9F952D91AB301F FOREIGN KEY (agenda_item_id) REFERENCES plg_association_agenda_item (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_resolution ADD CONSTRAINT FK_7C9F952DFFA0C224 FOREIGN KEY (office_id) REFERENCES plg_association_office (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_resolution ADD CONSTRAINT FK_7C9F952D2DE62210 FOREIGN KEY (previous_id) REFERENCES plg_association_resolution (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_voter ADD CONSTRAINT FK_4E53C25667433D9C FOREIGN KEY (meeting_id) REFERENCES plg_association_meeting (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_association_voter ADD CONSTRAINT FK_4E53C2567597D3FE FOREIGN KEY (member_id) REFERENCES plg_association_member (id) ON DELETE SET NULL',
        );
        $this->addSql(
            'ALTER TABLE plg_association_voter ADD CONSTRAINT FK_4E53C25624DC910F FOREIGN KEY (proxy_holder_id) REFERENCES plg_association_voter (id) ON DELETE SET NULL',
        );
        $this->addSql('ALTER TABLE plg_association_membership_type ADD voting_right TINYINT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE plg_association_assent DROP FOREIGN KEY FK_C74FD0EF12A1C43A');
        $this->addSql('ALTER TABLE plg_association_assent DROP FOREIGN KEY FK_C74FD0EFEBB4B8AD');
        $this->addSql('ALTER TABLE plg_association_candidate DROP FOREIGN KEY FK_3A3EE49012A1C43A');
        $this->addSql('ALTER TABLE plg_association_candidate DROP FOREIGN KEY FK_3A3EE4907597D3FE');
        $this->addSql('ALTER TABLE plg_association_candidate DROP FOREIGN KEY FK_3A3EE490E2C35FC');
        $this->addSql('ALTER TABLE plg_association_cast DROP FOREIGN KEY FK_10834E2412A1C43A');
        $this->addSql('ALTER TABLE plg_association_cast DROP FOREIGN KEY FK_10834E24EBB4B8AD');
        $this->addSql('ALTER TABLE plg_association_cast DROP FOREIGN KEY FK_10834E2491BD8781');
        $this->addSql('ALTER TABLE plg_association_meeting DROP FOREIGN KEY FK_91EE9E3BCA2E7D4C');
        $this->addSql('ALTER TABLE plg_association_meeting DROP FOREIGN KEY FK_91EE9E3BAB159F5');
        $this->addSql('ALTER TABLE plg_association_meeting DROP FOREIGN KEY FK_91EE9E3B8CA3C745');
        $this->addSql('ALTER TABLE plg_association_meeting DROP FOREIGN KEY FK_91EE9E3BB946AF23');
        $this->addSql('ALTER TABLE plg_association_resolution DROP FOREIGN KEY FK_7C9F952D67433D9C');
        $this->addSql('ALTER TABLE plg_association_resolution DROP FOREIGN KEY FK_7C9F952D91AB301F');
        $this->addSql('ALTER TABLE plg_association_resolution DROP FOREIGN KEY FK_7C9F952DFFA0C224');
        $this->addSql('ALTER TABLE plg_association_resolution DROP FOREIGN KEY FK_7C9F952D2DE62210');
        $this->addSql('ALTER TABLE plg_association_voter DROP FOREIGN KEY FK_4E53C25667433D9C');
        $this->addSql('ALTER TABLE plg_association_voter DROP FOREIGN KEY FK_4E53C2567597D3FE');
        $this->addSql('ALTER TABLE plg_association_voter DROP FOREIGN KEY FK_4E53C25624DC910F');
        $this->addSql('DROP TABLE plg_association_assent');
        $this->addSql('DROP TABLE plg_association_candidate');
        $this->addSql('DROP TABLE plg_association_cast');
        $this->addSql('DROP TABLE plg_association_meeting');
        $this->addSql('DROP TABLE plg_association_resolution');
        $this->addSql('DROP TABLE plg_association_voter');
        $this->addSql('ALTER TABLE plg_association_membership_type DROP voting_right');
    }
}
