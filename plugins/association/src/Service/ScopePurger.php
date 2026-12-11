<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Publisher\PluginSettings\ScopedDataInterface;
use Doctrine\DBAL\Connection;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Override;
use Symfony\Component\DependencyInjection\Attribute\Target;

final readonly class ScopePurger implements ScopedDataInterface
{
    private const string ORGANIZATION = 'organization_id IN (SELECT id FROM plg_association_organization WHERE scope_id <=> ?)';
    private const string MEETING =
        'meeting_id IN (SELECT m.id FROM plg_association_meeting m JOIN plg_association_assembly a ON a.id = m.assembly_id WHERE a.' . self::ORGANIZATION . ')';
    private const string RESOLUTION = 'resolution_id IN (SELECT id FROM plg_association_resolution WHERE ' . self::MEETING . ')';

    public function __construct(
        private Connection $connection,
        #[Target('privateStorage')]
        private FilesystemOperator $privateStorage,
    ) {}

    #[Override]
    public function purgeScope(string $scopeId): void
    {
        $this->purge($scopeId);
    }

    public function purgeAssemblies(?string $scopeId): void
    {
        $this->connection->transactional(function (Connection $connection) use ($scopeId): void {
            $this->purgeDemands($connection, $scopeId);
            $this->purgeMeetings($connection, $scopeId);
            $connection->executeStatement('DELETE FROM plg_association_motion WHERE ' . self::ORGANIZATION, [$scopeId]);
            $connection->executeStatement('DELETE FROM plg_association_assembly WHERE ' . self::ORGANIZATION, [$scopeId]);
        });
    }

    public function purgeFinanceRecords(?string $scopeId): void
    {
        $this->connection->transactional(function (Connection $connection) use ($scopeId): void {
            $this->purgeFinances($connection, $scopeId);
        });
    }

    public function purge(?string $scopeId): void
    {
        $this->connection->transactional(function (Connection $connection) use ($scopeId): void {
            $this->purgeFinances($connection, $scopeId);
            $this->purgeDemands($connection, $scopeId);
            $this->purgeMeetings($connection, $scopeId);
            $connection->executeStatement('DELETE FROM plg_association_motion WHERE ' . self::ORGANIZATION, [$scopeId]);
            $connection->executeStatement('DELETE FROM plg_association_assembly WHERE ' . self::ORGANIZATION, [$scopeId]);
            $connection->executeStatement('DELETE FROM plg_association_register_export WHERE ' . self::ORGANIZATION, [$scopeId]);
            $connection->executeStatement('DELETE FROM plg_association_register_import WHERE ' . self::ORGANIZATION, [$scopeId]);
            $connection->executeStatement('UPDATE plg_association_member SET payer_id = NULL WHERE ' . self::ORGANIZATION, [$scopeId]);
            $connection->executeStatement('DELETE FROM plg_association_member WHERE ' . self::ORGANIZATION, [$scopeId]);
            $connection->executeStatement('DELETE FROM plg_association_organization WHERE scope_id <=> ?', [$scopeId]);
        });
    }

    private function purgeBooks(Connection $connection, ?string $scopeId): void
    {
        $bookings = 'booking_id IN (SELECT id FROM plg_association_booking WHERE ' . self::ORGANIZATION . ')';
        $keys = $connection->fetchFirstColumn('SELECT storage_key FROM plg_association_voucher WHERE ' . $bookings, [$scopeId]);
        $statements = [
            'DELETE FROM plg_association_voucher WHERE ' . $bookings,
            'DELETE FROM plg_association_booking_revision WHERE ' . $bookings,
            'DELETE FROM plg_association_audit_confirmation WHERE report_id IN (SELECT id FROM plg_association_report WHERE ' . self::ORGANIZATION . ')',
            'DELETE FROM plg_association_report WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_cash_count WHERE account_id IN (SELECT id FROM plg_association_money_account WHERE ' . self::ORGANIZATION . ')',
            'DELETE FROM plg_association_allowance WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_allowance_declaration WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_reserve_movement WHERE reserve_id IN (SELECT id FROM plg_association_reserve WHERE ' . self::ORGANIZATION . ')',
            'DELETE FROM plg_association_reserve WHERE ' . self::ORGANIZATION,
            'UPDATE plg_association_booking SET transfer_id = NULL, reverses_id = NULL WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_booking WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_closing WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_retention_hold WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_books_export WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_category WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_money_account WHERE ' . self::ORGANIZATION,
            'UPDATE plg_association_organization SET books_closed_through = NULL WHERE scope_id <=> ?',
        ];
        foreach ($statements as $statement) {
            $connection->executeStatement($statement, [$scopeId]);
        }
        foreach ($keys as $key) {
            try {
                $this->privateStorage->delete((string) $key);
            } catch (FilesystemException) {
                continue;
            }
        }
    }

    private function purgeFinances(Connection $connection, ?string $scopeId): void
    {
        $this->purgeBooks($connection, $scopeId);
        $charges = 'charge_id IN (SELECT id FROM plg_association_charge WHERE ' . self::ORGANIZATION . ')';
        $collections = 'collection_id IN (SELECT id FROM plg_association_collection WHERE ' . self::ORGANIZATION . ')';
        $statements = [
            'DELETE FROM plg_association_allocation WHERE ' . $charges,
            'DELETE FROM plg_association_debit_charge WHERE ' . $charges,
            'DELETE FROM plg_association_notice_charge WHERE ' . $charges,
            'DELETE FROM plg_association_debit WHERE ' . $collections,
            'DELETE FROM plg_association_notice WHERE ' . self::ORGANIZATION,
            'UPDATE plg_association_charge SET corrects_id = NULL WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_charge WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_dues_run WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_dues_rate WHERE schedule_id IN (SELECT id FROM plg_association_dues_schedule WHERE ' . self::ORGANIZATION . ')',
            'DELETE FROM plg_association_dues_schedule WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_collection WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_donation WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_bank_entry WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_bank_statement WHERE ' . self::ORGANIZATION,
            'UPDATE plg_association_receipt SET replaces_id = NULL WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_receipt WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_contact WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_mandate WHERE ' . self::ORGANIZATION,
            'DELETE FROM plg_association_exemption_notice WHERE ' . self::ORGANIZATION,
        ];
        foreach ($statements as $statement) {
            $connection->executeStatement($statement, [$scopeId]);
        }
    }

    private function purgeDemands(Connection $connection, ?string $scopeId): void
    {
        $connection->executeStatement('DELETE FROM plg_association_supporter WHERE demand_id IN (SELECT id FROM plg_association_demand WHERE '
        . self::ORGANIZATION
        . ')', [$scopeId]);
        $connection->executeStatement('DELETE FROM plg_association_demand WHERE ' . self::ORGANIZATION, [$scopeId]);
    }

    private function purgeMeetings(Connection $connection, ?string $scopeId): void
    {
        $connection->executeStatement('DELETE FROM plg_association_signature WHERE minutes_id IN (SELECT id FROM plg_association_minutes WHERE '
        . self::MEETING
        . ')', [$scopeId]);
        $connection->executeStatement('UPDATE plg_association_minutes SET supersedes_id = NULL WHERE ' . self::MEETING, [$scopeId]);
        $connection->executeStatement('DELETE FROM plg_association_minutes WHERE ' . self::MEETING, [$scopeId]);
        $connection->executeStatement('DELETE FROM plg_association_cast WHERE ' . self::RESOLUTION, [$scopeId]);
        $connection->executeStatement('DELETE FROM plg_association_exclusion WHERE ' . self::RESOLUTION, [$scopeId]);
        $connection->executeStatement('DELETE FROM plg_association_assent WHERE ' . self::RESOLUTION, [$scopeId]);
        $connection->executeStatement('DELETE FROM plg_association_candidate WHERE ' . self::RESOLUTION, [$scopeId]);
        $connection->executeStatement('UPDATE plg_association_resolution SET previous_id = NULL WHERE ' . self::MEETING, [$scopeId]);
        $connection->executeStatement('DELETE FROM plg_association_resolution WHERE ' . self::MEETING, [$scopeId]);
        $connection->executeStatement('UPDATE plg_association_voter SET proxy_holder_id = NULL WHERE ' . self::MEETING, [$scopeId]);
        $connection->executeStatement('DELETE FROM plg_association_voter WHERE ' . self::MEETING, [$scopeId]);
        $connection->executeStatement('DELETE FROM plg_association_meeting WHERE assembly_id IN (SELECT id FROM plg_association_assembly WHERE '
        . self::ORGANIZATION
        . ')', [$scopeId]);
    }
}
