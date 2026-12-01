<?php declare(strict_types=1);

namespace ModuleProposalMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Proposal module - a change remembers the place it was proposed in';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mod_proposal_change ADD place VARCHAR(64) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_change_proposal_place ON mod_proposal_change (place)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_change_proposal_place ON mod_proposal_change');
        $this->addSql('ALTER TABLE mod_proposal_change DROP place');
    }
}
