<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Publisher\PluginSettings\ScopedDataInterface;
use Doctrine\DBAL\Connection;
use Override;

final readonly class ScopePurger implements ScopedDataInterface
{
    private const string ORGANIZATION = 'organization_id IN (SELECT id FROM plg_association_organization WHERE scope_id <=> ?)';

    public function __construct(
        private Connection $connection,
    ) {}

    #[Override]
    public function purgeScope(string $scopeId): void
    {
        $this->purge($scopeId);
    }

    public function purgeAssemblies(?string $scopeId): void
    {
        $this->connection->transactional(static function (Connection $connection) use ($scopeId): void {
            $connection->executeStatement('DELETE FROM plg_association_motion WHERE ' . self::ORGANIZATION, [$scopeId]);
            $connection->executeStatement('DELETE FROM plg_association_assembly WHERE ' . self::ORGANIZATION, [$scopeId]);
        });
    }

    public function purge(?string $scopeId): void
    {
        $this->connection->transactional(static function (Connection $connection) use ($scopeId): void {
            $connection->executeStatement('DELETE FROM plg_association_motion WHERE ' . self::ORGANIZATION, [$scopeId]);
            $connection->executeStatement('DELETE FROM plg_association_assembly WHERE ' . self::ORGANIZATION, [$scopeId]);
            $connection->executeStatement('DELETE FROM plg_association_register_export WHERE ' . self::ORGANIZATION, [$scopeId]);
            $connection->executeStatement('DELETE FROM plg_association_register_import WHERE ' . self::ORGANIZATION, [$scopeId]);
            $connection->executeStatement('UPDATE plg_association_member SET payer_id = NULL WHERE ' . self::ORGANIZATION, [$scopeId]);
            $connection->executeStatement('DELETE FROM plg_association_member WHERE ' . self::ORGANIZATION, [$scopeId]);
            $connection->executeStatement('DELETE FROM plg_association_organization WHERE scope_id <=> ?', [$scopeId]);
        });
    }
}
