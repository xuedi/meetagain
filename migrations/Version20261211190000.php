<?php declare(strict_types=1);

namespace AppMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds comment_attachment (encrypted files on a comment), comment.edited_at and topic_unsubscribe (members who stopped the reply mail of a topic)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE comment_attachment (id INT AUTO_INCREMENT NOT NULL, position INT NOT NULL, original_name VARCHAR(255) NOT NULL, mime_type VARCHAR(100) NOT NULL, size INT NOT NULL, key_id VARCHAR(64) NOT NULL, storage_key VARCHAR(64) DEFAULT NULL, width INT DEFAULT NULL, height INT DEFAULT NULL, thumbnail_key VARCHAR(64) DEFAULT NULL, display_key VARCHAR(64) DEFAULT NULL, rendition_size INT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, comment_id INT NOT NULL, uploader_id INT DEFAULT NULL, INDEX IDX_FBBE539BF8697D13 (comment_id), INDEX IDX_FBBE539B16678C77 (uploader_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE topic_unsubscribe (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, topic_id INT NOT NULL, UNIQUE INDEX uniq_topic_unsubscribe (user_id, topic_id), INDEX IDX_7E12AA76A76ED395 (user_id), INDEX IDX_7E12AA761F55203D (topic_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql('ALTER TABLE comment_attachment ADD CONSTRAINT FK_FBBE539BF8697D13 FOREIGN KEY (comment_id) REFERENCES comment (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE comment_attachment ADD CONSTRAINT FK_FBBE539B16678C77 FOREIGN KEY (uploader_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE topic_unsubscribe ADD CONSTRAINT FK_7E12AA76A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE topic_unsubscribe ADD CONSTRAINT FK_7E12AA761F55203D FOREIGN KEY (topic_id) REFERENCES topic (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE comment ADD edited_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE comment_attachment DROP FOREIGN KEY FK_FBBE539BF8697D13');
        $this->addSql('ALTER TABLE comment_attachment DROP FOREIGN KEY FK_FBBE539B16678C77');
        $this->addSql('ALTER TABLE topic_unsubscribe DROP FOREIGN KEY FK_7E12AA76A76ED395');
        $this->addSql('ALTER TABLE topic_unsubscribe DROP FOREIGN KEY FK_7E12AA761F55203D');
        $this->addSql('DROP TABLE comment_attachment');
        $this->addSql('DROP TABLE topic_unsubscribe');
        $this->addSql('ALTER TABLE comment DROP edited_at');
    }
}
