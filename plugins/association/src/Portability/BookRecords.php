<?php declare(strict_types=1);

namespace Plugin\Association\Portability;

use App\Entity\Event;
use App\Portability\ImageWriterInterface;
use App\Portability\ImportContext;
use App\Portability\Outcome;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\Booking;
use Plugin\Association\Entity\BookingRevision;
use Plugin\Association\Entity\CashCount;
use Plugin\Association\Entity\Category;
use Plugin\Association\Entity\CategoryDirection;
use Plugin\Association\Entity\Closing;
use Plugin\Association\Entity\MoneyAccount;
use Plugin\Association\Entity\MoneyAccountKind;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\BookingRepository;
use Plugin\Association\Repository\BookingRevisionRepository;
use Plugin\Association\Repository\CashCountRepository;
use Plugin\Association\Repository\CategoryRepository;
use Plugin\Association\Repository\ClosingRepository;
use Plugin\Association\Repository\MoneyAccountRepository;
use Plugin\Association\Service\CashService;
use Plugin\Association\Service\ClosingService;
use Plugin\Association\Service\VoucherService;

readonly class BookRecords
{
    public const string KIND_ACCOUNTS = 'association_money_accounts';
    public const string KIND_CATEGORIES = 'association_categories';
    public const string KIND_BOOKINGS = 'association_bookings';
    public const string KIND_VOUCHERS = 'association_vouchers';
    public const string KIND_CLOSINGS = 'association_closings';

    private const string DATE = '!Y-m-d';

    public function __construct(
        private MoneyAccountRepository $accounts,
        private CategoryRepository $categories,
        private BookingRepository $bookings,
        private BookingRevisionRepository $revisions,
        private ClosingRepository $closings,
        private CashCountRepository $counts,
        private VoucherService $vouchers,
        private ClosingService $closingService,
        private CashService $cash,
        private EntityManagerInterface $em,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function export(Organization $organization, ImageWriterInterface $files): array
    {
        $bookings = $this->bookings->findForOrganization($organization);

        return [
            'books_settings' => [
                'closed_through' => $organization->getBooksClosedThrough()?->format('Y-m-d'),
                'datev_consultant' => $organization->getDatevConsultant(),
                'datev_client' => $organization->getDatevClient(),
                'datev_account_length' => $organization->getDatevAccountLength(),
            ],
            'money_accounts' => array_map(static fn(MoneyAccount $account): array => [
                'ref' => $account->getId(),
                'kind' => $account->getKind()->value,
                'name' => $account->getName(),
                'iban' => $account->getIban(),
                'event_ref' => $account->getEvent()?->getId(),
                'export_account' => $account->getExportAccount(),
                'opening_balance' => $account->getOpeningBalance(),
                'opening_on' => $account->getOpeningOn()->format('Y-m-d'),
                'closed_on' => $account->getClosedOn()?->format('Y-m-d'),
                'archived' => $account->isArchived(),
                'position' => $account->getPosition(),
            ], $this->accounts->findForOrganization($organization)),
            'categories' => array_map(static fn(Category $category): array => [
                'ref' => $category->getId(),
                'name' => $category->getName(),
                'direction' => $category->getDirection()->value,
                'sphere' => $category->getSphere(),
                'role' => $category->getRole(),
                'export_account' => $category->getExportAccount(),
                'position' => $category->getPosition(),
                'archived' => $category->isArchived(),
            ], $this->categories->findForOrganization($organization)),
            'bookings' => array_map(fn(Booking $booking): array => [
                'voucher' => $booking->getVoucherNumber(),
                'voucher_year' => $booking->getVoucherYear(),
                'voucher_sequence' => $booking->getVoucherSequence(),
                'account_ref' => $booking->getAccount()->getId(),
                'booked_on' => $booking->getBookedOn()->format('Y-m-d'),
                'amount' => $booking->getAmount(),
                'category_ref' => $booking->getCategory()?->getId(),
                'sphere' => $booking->getSphere(),
                'text' => $booking->getText(),
                'counterparty' => $booking->getCounterparty(),
                'entry_ref' => $booking->getEntry()?->getId(),
                'transfer' => $booking->getTransfer()?->getVoucherNumber(),
                'reverses' => $booking->getReverses()?->getVoucherNumber(),
                'created_by' => $booking->getCreatedBy(),
                'created_at' => $booking->getCreatedAt()->format(DateTimeInterface::ATOM),
                'revisions' => $this->revisionRows($booking),
                'vouchers' => $this->exportVouchers($booking, $files),
            ], $bookings),
            'closings' => array_map(static fn(Closing $closing): array => [
                'closed_through' => $closing->getClosedThrough()->format('Y-m-d'),
                'previous_through' => $closing->getPreviousThrough()?->format('Y-m-d'),
                'checksum' => $closing->getChecksum(),
                'previous_checksum' => $closing->getPreviousChecksum(),
                'booking_count' => $closing->getBookingCount(),
                'closed_by' => $closing->getClosedBy(),
                'closed_at' => $closing->getClosedAt()->format(DateTimeInterface::ATOM),
            ], $this->closings->findForOrganization($organization)),
            'cash_counts' => array_map(static fn(CashCount $count): array => [
                'account_ref' => $count->getAccount()->getId(),
                'counted_on' => $count->getCountedOn()->format('Y-m-d'),
                'denominations' => $count->getDenominations(),
                'counted' => $count->getCounted(),
                'book_balance' => $count->getBookBalance(),
                'counted_by' => $count->getCountedBy(),
                'witness' => $count->getWitness(),
                'checksum' => $count->getChecksum(),
                'difference' => $count->getDifference()?->getVoucherNumber(),
                'created_at' => $count->getCreatedAt()->format(DateTimeInterface::ATOM),
            ], $this->counts->findForOrganization($organization)),
        ];
    }

    /**
     * @param array<array-key, mixed> $rows
     * @return array<string, Booking> voucher number => booking
     */
    public function import(array $rows, Organization $organization, ImportContext $context): array
    {
        $isNew = $organization->getId() === null;
        $accounts = $this->importAccounts($rows, $organization, $context, $isNew);
        $categories = $this->importCategories($rows, $organization, $context, $isNew);
        $bookings = $this->importBookings($rows, $organization, $context, $accounts, $categories, $isNew);
        $this->importClosings($rows, $organization, $context, $bookings, $isNew);
        $this->importCounts($rows, $context, $accounts, $bookings, $isNew);
        $settings = is_array($rows['books_settings'] ?? null) ? $rows['books_settings'] : [];
        if ($organization->getDatevConsultant() === null) {
            $organization->setDatevConsultant(is_int($settings['datev_consultant'] ?? null) ? $settings['datev_consultant'] : null);
            $organization->setDatevClient(is_int($settings['datev_client'] ?? null) ? $settings['datev_client'] : null);
            $organization->setDatevAccountLength(is_int($settings['datev_account_length'] ?? null) ? $settings['datev_account_length'] : 4);
        }

        return $bookings;
    }

    /**
     * @return list<array{path: string, name: string, checksum: string, uploaded_by: string, uploaded_at: string}>
     */
    private function exportVouchers(Booking $booking, ImageWriterInterface $files): array
    {
        $exported = [];
        foreach ($this->vouchers->of($booking) as $voucher) {
            $contents = $this->vouchers->contents($voucher);
            if ($contents === null) {
                continue;
            }
            $extension = VoucherService::TYPES[$voucher->getMimeType()] ?? 'bin';
            $exported[] = [
                'path' => $files->addFile(sprintf('association_voucher_%s.%s', $voucher->getChecksum(), $extension), $contents),
                'name' => $voucher->getFileName(),
                'checksum' => $voucher->getChecksum(),
                'uploaded_by' => $voucher->getUploadedBy(),
                'uploaded_at' => $voucher->getUploadedAt()->format(DateTimeInterface::ATOM),
            ];
        }

        return $exported;
    }

    /**
     * @param array<array-key, mixed> $rows
     * @return array<int|string, MoneyAccount>
     */
    private function importAccounts(array $rows, Organization $organization, ImportContext $context, bool $isNew): array
    {
        $existing = [];
        foreach ($isNew ? [] : $this->accounts->findForOrganization($organization) as $account) {
            $existing[$account->getName()] = $account;
        }
        $mapped = [];
        foreach ($this->rowsOf($rows, 'money_accounts') as $row) {
            $kind = MoneyAccountKind::tryFrom((string) ($row['kind'] ?? ''));
            $name = (string) ($row['name'] ?? '');
            $ref = $row['ref'] ?? null;
            $openingOn = $this->date($row['opening_on'] ?? null);
            if ($kind === null || $name === '' || !is_int($ref) && !is_string($ref) || $openingOn === null) {
                $context->count(self::KIND_ACCOUNTS, Outcome::Dropped);
                continue;
            }
            if (isset($existing[$name])) {
                $mapped[$ref] = $existing[$name];
                $context->count(self::KIND_ACCOUNTS, Outcome::Matched);
                continue;
            }
            $account = new MoneyAccount($organization, $kind, $name, $openingOn, new DateTimeImmutable());
            $account->setIban($this->text($row['iban'] ?? null));
            $account->setExportAccount($this->text($row['export_account'] ?? null));
            $account->setOpeningBalance((int) ($row['opening_balance'] ?? 0));
            $account->setClosedOn($this->date($row['closed_on'] ?? null));
            $account->setArchived((bool) ($row['archived'] ?? false));
            $account->setPosition((int) ($row['position'] ?? 0));
            $event = $context->resolveRef(Event::class, $row['event_ref'] ?? null);
            $account->setEvent($event instanceof Event ? $event : null);
            $this->em->persist($account);
            $mapped[$ref] = $account;
            $context->count(self::KIND_ACCOUNTS, Outcome::Created);
        }

        return $mapped;
    }

    /**
     * @param array<array-key, mixed> $rows
     * @return array<int|string, Category>
     */
    private function importCategories(array $rows, Organization $organization, ImportContext $context, bool $isNew): array
    {
        $existing = [];
        foreach ($isNew ? [] : $this->categories->findForOrganization($organization) as $category) {
            $existing[$category->getName()] = $category;
        }
        $mapped = [];
        foreach ($this->rowsOf($rows, 'categories') as $row) {
            $direction = CategoryDirection::tryFrom((string) ($row['direction'] ?? ''));
            $name = (string) ($row['name'] ?? '');
            $ref = $row['ref'] ?? null;
            if ($direction === null || $name === '' || !is_int($ref) && !is_string($ref)) {
                $context->count(self::KIND_CATEGORIES, Outcome::Dropped);
                continue;
            }
            if (isset($existing[$name])) {
                $mapped[$ref] = $existing[$name];
                $context->count(self::KIND_CATEGORIES, Outcome::Matched);
                continue;
            }
            $category = new Category($organization, $name, $direction, (string) ($row['sphere'] ?? ''), new DateTimeImmutable());
            $category->setRole($this->text($row['role'] ?? null));
            $category->setExportAccount($this->text($row['export_account'] ?? null));
            $category->setPosition((int) ($row['position'] ?? 0));
            $category->setArchived((bool) ($row['archived'] ?? false));
            $this->em->persist($category);
            $mapped[$ref] = $category;
            $context->count(self::KIND_CATEGORIES, Outcome::Created);
        }

        return $mapped;
    }

    /**
     * @param array<array-key, mixed> $rows
     * @param array<int|string, MoneyAccount> $accounts
     * @param array<int|string, Category> $categories
     * @return array<string, Booking> voucher number => booking, imported and existing
     */
    private function importBookings(array $rows, Organization $organization, ImportContext $context, array $accounts, array $categories, bool $isNew): array
    {
        $byVoucher = [];
        foreach ($isNew ? [] : $this->bookings->findForOrganization($organization) as $booking) {
            $byVoucher[$booking->getVoucherNumber()] = $booking;
        }
        $created = [];
        foreach ($this->rowsOf($rows, 'bookings') as $row) {
            $voucher = (string) ($row['voucher'] ?? '');
            $account = $accounts[$row['account_ref'] ?? ''] ?? null;
            $bookedOn = $this->date($row['booked_on'] ?? null);
            $categoryRef = $row['category_ref'] ?? null;
            $category = $categoryRef === null ? null : $categories[$categoryRef] ?? null;
            $isBroken = $account === null || $bookedOn === null || $voucher === '' || $categoryRef !== null && $category === null;
            if ($isBroken) {
                $context->count(self::KIND_BOOKINGS, Outcome::Dropped);
                continue;
            }
            if (isset($byVoucher[$voucher])) {
                $context->count(self::KIND_BOOKINGS, Outcome::Matched);
                continue;
            }
            $booking = new Booking(
                $organization,
                $account,
                $bookedOn,
                (int) ($row['amount'] ?? 0),
                (int) ($row['voucher_year'] ?? 0),
                (int) ($row['voucher_sequence'] ?? 0),
                (string) ($row['created_by'] ?? ''),
                $this->timestamp($row['created_at'] ?? null),
            );
            $booking->classify($category, $this->text($row['sphere'] ?? null));
            $booking->setText((string) ($row['text'] ?? ''));
            $booking->setCounterparty($this->text($row['counterparty'] ?? null));
            $entry = $context->resolveRef(BankEntry::class, $row['entry_ref'] ?? null);
            $booking->setEntry($entry instanceof BankEntry ? $entry : null);
            $this->em->persist($booking);
            foreach (is_array($row['revisions'] ?? null) ? $row['revisions'] : [] as $revision) {
                if (is_array($revision) && is_array($revision['previous'] ?? null)) {
                    /** @var array<string, int|string|null> $previous */
                    $previous = $revision['previous'];
                    $this->em->persist(
                        new BookingRevision($booking, $previous, (string) ($revision['changed_by'] ?? ''), $this->timestamp($revision['changed_at'] ?? null)),
                    );
                }
            }
            $this->importVouchers($booking, is_array($row['vouchers'] ?? null) ? $row['vouchers'] : [], $context);
            $byVoucher[$voucher] = $booking;
            $created[] = [$booking, $row];
            $context->count(self::KIND_BOOKINGS, Outcome::Created);
        }
        foreach ($created as [$booking, $row]) {
            $booking->setTransfer($byVoucher[(string) ($row['transfer'] ?? '')] ?? null);
            $booking->setReverses($byVoucher[(string) ($row['reverses'] ?? '')] ?? null);
        }

        return $byVoucher;
    }

    /**
     * @param array<array-key, mixed> $vouchers
     */
    private function importVouchers(Booking $booking, array $vouchers, ImportContext $context): void
    {
        foreach ($vouchers as $row) {
            if (!is_array($row)) {
                continue;
            }
            $contents = $context->archivedFile($row['path'] ?? null, VoucherService::MAX_BYTES);
            $isIntact = $contents !== null && hash('sha256', $contents) === ($row['checksum'] ?? null) && $this->vouchers->detectType($contents) !== null;
            if (!$isIntact) {
                $context->count(self::KIND_VOUCHERS, Outcome::Dropped);
                continue;
            }
            if (!$context->isDryRun()) {
                $this->vouchers->store($booking, (string) ($row['name'] ?? ''), $contents, (string) ($row['uploaded_by'] ?? ''));
            }
            $context->count(self::KIND_VOUCHERS, Outcome::Created);
        }
    }

    /**
     * @param array<array-key, mixed> $rows
     * @param array<string, Booking> $bookings
     */
    private function importClosings(array $rows, Organization $organization, ImportContext $context, array $bookings, bool $isNew): void
    {
        if (!$isNew && $this->closings->findForOrganization($organization) !== []) {
            foreach ($this->rowsOf($rows, 'closings') as $row) {
                $context->count(self::KIND_CLOSINGS, Outcome::Matched);
            }

            return;
        }
        $previousChecksum = null;
        $isFirst = true;
        $lastThrough = null;
        foreach ($this->rowsOf($rows, 'closings') as $row) {
            $through = $this->date($row['closed_through'] ?? null);
            $previousThrough = $this->date($row['previous_through'] ?? null);
            $chainFrom = $isFirst ? $this->text($row['previous_checksum'] ?? null) : $previousChecksum;
            $range = [];
            foreach ($bookings as $booking) {
                $inRange =
                    $through !== null && $booking->getBookedOn() <= $through && ($previousThrough === null || $booking->getBookedOn() > $previousThrough);
                if ($inRange) {
                    $range[] = $booking;
                }
            }
            $checksum = (string) ($row['checksum'] ?? '');
            if ($through === null || $checksum !== $this->closingService->checksum($chainFrom, $range)) {
                $context->count(self::KIND_CLOSINGS, Outcome::Dropped);
                break;
            }
            $this->em->persist(
                new Closing(
                    $organization,
                    $through,
                    $previousThrough,
                    $checksum,
                    $chainFrom,
                    (int) ($row['booking_count'] ?? count($range)),
                    (string) ($row['closed_by'] ?? ''),
                    $this->timestamp($row['closed_at'] ?? null),
                ),
            );
            $previousChecksum = $checksum;
            $isFirst = false;
            $lastThrough = $through;
            $context->count(self::KIND_CLOSINGS, Outcome::Created);
        }
        if ($lastThrough !== null) {
            $organization->setBooksClosedThrough($lastThrough);
        }
    }

    /**
     * @param array<array-key, mixed> $rows
     * @param array<int|string, MoneyAccount> $accounts
     * @param array<string, Booking> $bookings
     */
    private function importCounts(array $rows, ImportContext $context, array $accounts, array $bookings, bool $isNew): void
    {
        if (!$isNew) {
            return;
        }
        foreach ($this->rowsOf($rows, 'cash_counts') as $row) {
            $account = $accounts[$row['account_ref'] ?? ''] ?? null;
            $countedOn = $this->date($row['counted_on'] ?? null);
            if ($account === null || $countedOn === null) {
                $context->count(self::KIND_BOOKINGS, Outcome::Dropped);
                continue;
            }
            /** @var array<int|string, int> $denominations */
            $denominations = is_array($row['denominations'] ?? null) ? $row['denominations'] : [];
            $count = new CashCount(
                $account,
                $countedOn,
                $denominations,
                (int) ($row['counted'] ?? 0),
                (int) ($row['book_balance'] ?? 0),
                (string) ($row['counted_by'] ?? ''),
                $this->text($row['witness'] ?? null),
                $this->timestamp($row['created_at'] ?? null),
            );
            $count->setDifference($bookings[(string) ($row['difference'] ?? '')] ?? null);
            $count->seal($this->cash->checksum($count));
            $this->em->persist($count);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function revisionRows(Booking $booking): array
    {
        $rows = [];
        foreach ($this->revisions->findForBooking($booking) as $revision) {
            $rows[] = [
                'previous' => $revision->getPrevious(),
                'changed_by' => $revision->getChangedBy(),
                'changed_at' => $revision->getChangedAt()->format(DateTimeInterface::ATOM),
            ];
        }

        return $rows;
    }

    /**
     * @param array<array-key, mixed> $rows
     * @return list<array<array-key, mixed>>
     */
    private function rowsOf(array $rows, string $key): array
    {
        $group = $rows[$key] ?? [];
        if (!is_array($group)) {
            return [];
        }

        return array_values(array_filter($group, is_array(...)));
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat(self::DATE, $value) : false;

        return $date === false ? null : $date;
    }

    private function timestamp(mixed $value): DateTimeImmutable
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value) : false;

        return $date === false ? new DateTimeImmutable() : $date;
    }
}
