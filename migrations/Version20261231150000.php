<?php declare(strict_types=1);

namespace AppMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Override;

final class Version20261231150000 extends AbstractMigration
{
    private const string MATCH_LOCK = 'data_hotfix.2026_12_30_match_location_cities';

    #[Override]
    public function getDescription(): string
    {
        return 'Drops the city text of a location once every text is matched to a city or the matching has run';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        if ($this->textsAreDisposable()) {
            $this->addSql('ALTER TABLE location DROP city');
        }
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql("ALTER TABLE location ADD COLUMN IF NOT EXISTS city VARCHAR(32) DEFAULT '' NOT NULL");
    }

    private function textsAreDisposable(): bool
    {
        $matched = $this->connection->fetchOne('SELECT 1 FROM app_state WHERE key_name = ?', [self::MATCH_LOCK]) !== false;

        return $matched || (int) $this->connection->fetchOne("SELECT COUNT(*) FROM location WHERE city_id IS NULL AND TRIM(city) != ''") === 0;
    }
}
