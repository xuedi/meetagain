<?php declare(strict_types=1);

namespace Plugin\Association\Portability;

use App\Portability\ImageWriterInterface;
use App\Portability\ImportContext;
use App\Portability\PluginSectionInterface;
use App\Portability\PurgeContext;
use App\Portability\Scope;
use App\Publisher\PluginSettings\Resolver;
use Override;
use Plugin\Association\Kernel;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\ScopePurger;

readonly class FinanceSection implements PluginSectionInterface
{
    public const string KEY = 'association_finances';

    public function __construct(
        private OrganizationService $organizations,
        private DuesRecords $duesRecords,
        private FinanceRecords $financeRecords,
        private SepaRecords $sepaRecords,
        private DonationRecords $donationRecords,
        private ScopePurger $purger,
        private Resolver $resolver,
    ) {}

    #[Override]
    public function getKey(): string
    {
        return self::KEY;
    }

    #[Override]
    public function getOrder(): int
    {
        return 120;
    }

    #[Override]
    public function getPluginKey(): string
    {
        return Kernel::KEY;
    }

    #[Override]
    public function getKindLabels(): array
    {
        return [
            DuesRecords::KIND_SCHEDULES => 'association_portability.kind_dues_schedules',
            DuesRecords::KIND_RUNS => 'association_portability.kind_dues_runs',
            SepaRecords::KIND_MANDATES => 'association_portability.kind_mandates',
            FinanceRecords::KIND_CHARGES => 'association_portability.kind_charges',
            SepaRecords::KIND_STATEMENTS => 'association_portability.kind_bank_statements',
            SepaRecords::KIND_ENTRIES => 'association_portability.kind_bank_entries',
            FinanceRecords::KIND_NOTICES => 'association_portability.kind_finance_notices',
            SepaRecords::KIND_COLLECTIONS => 'association_portability.kind_collections',
            DonationRecords::KIND_NOTICES => 'association_portability.kind_exemption_notices',
            DonationRecords::KIND_DONORS => 'association_portability.kind_donors',
            DonationRecords::KIND_RECEIPTS => 'association_portability.kind_receipts',
            DonationRecords::KIND_DONATIONS => 'association_portability.kind_donations',
        ];
    }

    #[Override]
    public function export(Scope $scope, ImageWriterInterface $images): array
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return [];
        }

        $dues = $this->duesRecords->export($organization);
        $ledger = $this->financeRecords->export($organization);
        $sepa = $this->sepaRecords->export($organization);
        $donations = $this->donationRecords->export($organization);

        return [...$dues, ...$ledger, ...$sepa, ...$donations];
    }

    #[Override]
    public function import(array $rows, ImportContext $context): void
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return;
        }

        $this->duesRecords->import($rows, $organization, $context);
        $created = $this->financeRecords->import($rows, $organization, $context);
        $this->sepaRecords->import($rows, $organization, $context);
        $this->financeRecords->importAllocationsOf($created, $context);
        $this->donationRecords->import($rows, $organization, $context);
    }

    #[Override]
    public function purge(PurgeContext $context): void
    {
        $this->purger->purgeFinanceRecords($this->resolver->resolveScopeId());
    }
}
