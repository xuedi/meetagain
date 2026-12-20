<?php declare(strict_types=1);

namespace AppMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drops the fediverse plugin - its tables, migration versions, activation, settings, task rows and queued messages';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS plg_fediverse_delivery');
        $this->addSql('DROP TABLE IF EXISTS plg_fediverse_follower');
        $this->addSql('DROP TABLE IF EXISTS plg_fediverse_publication');
        $this->addSql('DROP TABLE IF EXISTS plg_fediverse_pending_event');
        $this->addSql('DROP TABLE IF EXISTS plg_fediverse_account');
        $this->addSql("DELETE FROM doctrine_migration_versions WHERE version LIKE 'PluginFediverseMigrations%'");
        $this->addSql("DELETE FROM plugin_activation WHERE plugin_key = 'fediverse'");
        $this->addSql("DELETE FROM plugin_settings WHERE plugin_key = 'fediverse'");
        $taskTables = ['mod_task_run', 'mod_task_action_setting', 'mod_task_action_request', 'mod_task_message'];
        if (!$this->connection->createSchemaManager()->tablesExist($taskTables)) {
            return;
        }

        $this->addSql("DELETE FROM mod_task_run WHERE identifier LIKE 'fediverse-%'");
        $this->addSql("DELETE FROM mod_task_action_setting WHERE identifier LIKE 'fediverse-%'");
        $this->addSql("DELETE FROM mod_task_action_request WHERE identifier LIKE 'fediverse-%'");
        $this->addSql("DELETE FROM mod_task_message WHERE body LIKE '%RunTask%' AND body LIKE '%fediverse-%'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE plg_fediverse_account (id INT AUTO_INCREMENT NOT NULL, scope_id VARCHAR(64) DEFAULT NULL, username VARCHAR(30) NOT NULL, public_key LONGTEXT NOT NULL, encrypted_private_key LONGTEXT NOT NULL, created_at DATETIME NOT NULL, locked_at DATETIME DEFAULT NULL, retired_at DATETIME DEFAULT NULL, INDEX idx_fediverse_account_scope (scope_id), UNIQUE INDEX uniq_fediverse_account_username (username), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_fediverse_delivery (id INT AUTO_INCREMENT NOT NULL, inbox VARCHAR(512) NOT NULL, activity LONGTEXT NOT NULL, attempts INT NOT NULL, due_at DATETIME NOT NULL, claim_token VARCHAR(32) DEFAULT NULL, claimed_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, account_id INT NOT NULL, INDEX idx_fediverse_delivery_due (due_at), INDEX idx_fediverse_delivery_claim (claim_token), INDEX IDX_153EAC359B6B5FBA (account_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_fediverse_follower (id INT AUTO_INCREMENT NOT NULL, actor_id VARCHAR(512) NOT NULL, inbox VARCHAR(512) NOT NULL, shared_inbox VARCHAR(512) DEFAULT NULL, follow_id VARCHAR(512) NOT NULL, created_at DATETIME NOT NULL, account_id INT NOT NULL, INDEX idx_fediverse_follower_actor (actor_id), UNIQUE INDEX uniq_fediverse_follower_account_actor (account_id, actor_id), INDEX IDX_9B6949639B6B5FBA (account_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_fediverse_pending_event (event_id INT NOT NULL, queued_at DATETIME NOT NULL, PRIMARY KEY (event_id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE plg_fediverse_publication (id INT AUTO_INCREMENT NOT NULL, event_id INT NOT NULL, event_starts_at DATETIME NOT NULL, document LONGTEXT NOT NULL, hash VARCHAR(64) NOT NULL, announced TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, deleted_at DATETIME DEFAULT NULL, account_id INT NOT NULL, INDEX idx_fediverse_publication_event (event_id), INDEX idx_fediverse_publication_start (event_starts_at), INDEX IDX_3A1D02489B6B5FBA (account_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'ALTER TABLE plg_fediverse_delivery ADD CONSTRAINT FK_153EAC359B6B5FBA FOREIGN KEY (account_id) REFERENCES plg_fediverse_account (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_fediverse_follower ADD CONSTRAINT FK_9B6949639B6B5FBA FOREIGN KEY (account_id) REFERENCES plg_fediverse_account (id) ON DELETE CASCADE',
        );
        $this->addSql(
            'ALTER TABLE plg_fediverse_publication ADD CONSTRAINT FK_3A1D02489B6B5FBA FOREIGN KEY (account_id) REFERENCES plg_fediverse_account (id) ON DELETE CASCADE',
        );
    }
}
