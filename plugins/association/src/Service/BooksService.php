<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\BooksChanged;
use Plugin\Association\Entity\Allocation;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\Booking;
use Plugin\Association\Entity\BookingRevision;
use Plugin\Association\Entity\Category;
use Plugin\Association\Entity\ChargeKind;
use Plugin\Association\Entity\EntryAssignment;
use Plugin\Association\Entity\MoneyAccount;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\AllocationRepository;
use Plugin\Association\Repository\BankEntryRepository;
use Plugin\Association\Repository\BookingRepository;
use Plugin\Association\Repository\BookingRevisionRepository;
use Plugin\Association\Repository\DonationRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class BooksService
{
    public function __construct(
        private BookingRepository $bookings,
        private BookingRevisionRepository $revisions,
        private AllocationRepository $allocations,
        private DonationRepository $donations,
        private BankEntryRepository $entries,
        private ChartService $chart,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private Connection $connection,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
    ) {}

    public function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    public function find(Organization $organization, int $id): ?Booking
    {
        return $this->bookings->findOneOfOrganization($organization, $id);
    }

    /**
     * @return list<Booking>
     */
    public function list(
        Organization $organization,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $through,
        ?MoneyAccount $account = null,
        ?Category $category = null,
        ?string $sphere = null,
    ): array {
        return $this->bookings->findInRange($organization, $from, $through, $account, $category, $sphere);
    }

    /**
     * @return list<BookingRevision>
     */
    public function revisionsOf(Booking $booking): array
    {
        return $this->revisions->findForBooking($booking);
    }

    public function reversalOf(Booking $booking): ?Booking
    {
        return $this->bookings->findReversalOf($booking);
    }

    public function balanceBefore(MoneyAccount $account, DateTimeImmutable $day): int
    {
        return $this->bookings->balanceBefore($account, $day);
    }

    public function balanceThrough(MoneyAccount $account, DateTimeImmutable $day): int
    {
        return $this->bookings->balanceThrough($account, $day);
    }

    public function isClosed(Booking $booking): bool
    {
        return $booking->getOrganization()->isBooksClosedOn($booking->getBookedOn());
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function bookingViolations(
        Organization $organization,
        MoneyAccount $account,
        DateTimeImmutable $bookedOn,
        int $amount,
        ?Category $category,
        ?string $sphere,
        ?Booking $replacing = null,
    ): array {
        $violations = [];
        $change = $replacing?->getAccount() === $account ? $amount - $replacing->getAmount() : $amount;
        if ($this->leavesCashNegative($account, $bookedOn, $change)) {
            $violations[] = new TranslatableMessage('association_admin_books.violation_cash_negative', ['%account%' => $account->getName()]);
        }
        if ($organization->isBooksClosedOn($bookedOn)) {
            $violations[] = new TranslatableMessage('association_admin_books.violation_closed', [
                '%date%' => $organization->getBooksClosedThrough()?->format('Y-m-d') ?? '',
            ]);
        }
        if ($amount === 0) {
            $violations[] = new TranslatableMessage('association_admin_books.violation_zero');
        }
        if ($account->getOrganization() !== $organization || !$account->isOpen()) {
            $violations[] = new TranslatableMessage('association_admin_books.violation_account');
        } elseif ($bookedOn->setTime(0, 0) < $account->getOpeningOn()) {
            $violations[] = new TranslatableMessage('association_admin_books.violation_before_opening', [
                '%date%' => $account->getOpeningOn()->format('Y-m-d'),
            ]);
        }
        if ($category !== null && ($category->getOrganization() !== $organization || $category->isArchived())) {
            $violations[] = new TranslatableMessage('association_admin_books.violation_category');
        }
        if ($sphere !== null && !in_array($sphere, $this->chart->spheres($organization), true)) {
            $violations[] = new TranslatableMessage('association_admin_books.violation_sphere');
        }

        return $violations;
    }

    public function book(
        Organization $organization,
        MoneyAccount $account,
        DateTimeImmutable $bookedOn,
        int $amount,
        Category $category,
        ?string $sphere,
        string $text,
        ?string $counterparty,
        ?User $actor,
        ?BankEntry $entry = null,
        ?Allocation $allocation = null,
    ): Booking {
        $booking = $this->entityManager->wrapInTransaction(function () use (
            $organization,
            $account,
            $bookedOn,
            $amount,
            $category,
            $sphere,
            $text,
            $counterparty,
            $actor,
            $entry,
            $allocation,
        ): Booking {
            $booking = $this->numbered($organization, $account, $bookedOn, $amount, $actor);
            $booking->classify($category, $sphere);
            $booking->setText($text);
            $booking->setCounterparty($counterparty);
            $booking->setEntry($entry);
            $booking->setAllocation($allocation);
            $this->entityManager->flush();

            return $booking;
        });
        $this->log(BooksChanged::BOOKED, (int) $booking->getId(), $actor, $booking->getVoucherNumber());

        return $booking;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function transferViolations(Organization $organization, MoneyAccount $from, MoneyAccount $to, DateTimeImmutable $day, int $amount): array
    {
        $violations = [];
        if ($from === $to) {
            $violations[] = new TranslatableMessage('association_admin_books.violation_same_account');
        }
        if ($amount <= 0) {
            $violations[] = new TranslatableMessage('association_admin_books.violation_zero');
        }
        foreach ([$from, $to] as $account) {
            foreach ($this->bookingViolations($organization, $account, $day, $account === $from ? -$amount : 1, null, null) as $violation) {
                $violations[] = $violation;
            }
        }

        return $this->distinct($violations);
    }

    /**
     * @return array{0: Booking, 1: Booking} the outgoing and the incoming booking
     */
    public function transfer(
        Organization $organization,
        MoneyAccount $from,
        MoneyAccount $to,
        DateTimeImmutable $day,
        int $amount,
        string $text,
        ?User $actor,
        ?BankEntry $entry = null,
    ): array {
        $pair = $this->entityManager->wrapInTransaction(function () use ($organization, $from, $to, $day, $amount, $text, $actor, $entry): array {
            $out = $this->numbered($organization, $from, $day, -$amount, $actor);
            $out->setText($text);
            $in = $this->numbered($organization, $to, $day, $amount, $actor);
            $in->setText($text);
            $out->setTransfer($in);
            $in->setTransfer($out);
            if ($entry !== null) {
                ($from->isBank() ? $out : $in)->setEntry($entry);
            }
            $this->entityManager->flush();

            return [$out, $in];
        });
        $this->log(BooksChanged::TRANSFERRED, (int) $pair[0]->getId(), $actor, $pair[0]->getVoucherNumber());

        return $pair;
    }

    public function isEditable(Booking $booking): bool
    {
        return !$this->isClosed($booking) && $booking->getReverses() === null && $this->reversalOf($booking) === null;
    }

    public function findEntry(Organization $organization, int $id): ?BankEntry
    {
        return $this->entries->findOneOfOrganization($organization, $id);
    }

    public function isAmountEditable(Booking $booking): bool
    {
        if (!$this->isEditable($booking) || $booking->isTransfer()) {
            return false;
        }

        return $booking->getEntry() === null && $booking->getAllocation() === null;
    }

    /**
     * @param array{account: int, booked_on: string, amount: int, category: ?int, sphere: ?string, text: string, counterparty: ?string} $before
     */
    public function saveEdit(Booking $booking, array $before, ?User $actor): void
    {
        if ($before === $booking->snapshot()) {
            return;
        }
        $this->entityManager->persist(new BookingRevision($booking, $before, (string) $actor?->getName(), $this->clock->now()));
        $booking->touch($this->clock->now());
        $this->entityManager->flush();
        $this->log(BooksChanged::EDITED, (int) $booking->getId(), $actor, $booking->getVoucherNumber());
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function reversalViolations(Booking $booking): array
    {
        $organization = $booking->getOrganization();
        if ($booking->getReverses() !== null || $this->reversalOf($booking) !== null) {
            return [new TranslatableMessage('association_admin_books.violation_reversed')];
        }
        if ($organization->isBooksClosedOn($this->today())) {
            return [new TranslatableMessage('association_admin_books.violation_closed', [
                '%date%' => $organization->getBooksClosedThrough()?->format('Y-m-d') ?? '',
            ])];
        }
        if ($this->leavesCashNegative($booking->getAccount(), $this->today(), -$booking->getAmount())) {
            return [new TranslatableMessage('association_admin_books.violation_cash_negative', ['%account%' => $booking->getAccount()->getName()])];
        }

        return [];
    }

    private function leavesCashNegative(MoneyAccount $account, DateTimeImmutable $day, int $change): bool
    {
        if ($change >= 0 || $account->isBank() || $account->getId() === null) {
            return false;
        }
        $onTheDay = $this->bookings->balanceThrough($account, $day);
        $atTheEnd = $this->bookings->finalBalance($account);

        return (min($onTheDay, $atTheEnd) + $change) < 0;
    }

    public function reverse(Booking $booking, ?User $actor): Booking
    {
        $organization = $booking->getOrganization();
        $day = $this->isClosed($booking) ? $this->today() : $booking->getBookedOn();
        $reversal = $this->entityManager->wrapInTransaction(function () use ($booking, $organization, $day, $actor): Booking {
            $reversal = $this->mirror($organization, $booking, $day, $actor);
            $partner = $booking->getTransfer();
            if ($partner !== null && $this->reversalOf($partner) === null) {
                $partnerReversal = $this->mirror($organization, $partner, $day, $actor);
                $reversal->setTransfer($partnerReversal);
                $partnerReversal->setTransfer($reversal);
            }
            $this->entityManager->flush();

            return $reversal;
        });
        $this->log(BooksChanged::REVERSED, (int) $booking->getId(), $actor, $booking->getVoucherNumber());

        return $reversal;
    }

    /**
     * @return array<int, int> bank entry id => booked sum
     */
    public function bookedSums(Organization $organization): array
    {
        return $this->bookings->sumsByEntry($organization);
    }

    /**
     * @param array<int, int>|null $sums
     */
    public function openAmountOf(BankEntry $entry, ?array $sums = null): int
    {
        $sums ??= $this->bookedSums($entry->getOrganization());

        return $entry->getAmount() - ($sums[(int) $entry->getId()] ?? 0);
    }

    /**
     * @return list<BankEntry> bank lines up to a day whose bookings do not sum to their amount
     */
    public function unbookedEntries(Organization $organization, ?DateTimeImmutable $through = null): array
    {
        $sums = $this->bookedSums($organization);
        $open = [];
        foreach ($this->entries->findForOrganization($organization) as $entry) {
            if ($through !== null && $entry->getBookedOn() > $through) {
                continue;
            }
            if ($this->openAmountOf($entry, $sums) !== 0) {
                $open[] = $entry;
            }
        }

        return $open;
    }

    /**
     * @return list<Booking>
     */
    public function bookingsOf(BankEntry $entry): array
    {
        return $this->bookings->findForEntry($entry);
    }

    /**
     * @return list<array{category: Category, amount: int}> what the matcher's result says the line was, up to its open amount
     */
    public function proposals(BankEntry $entry): array
    {
        $organization = $entry->getOrganization();
        $byRole = [];
        foreach ($this->allocations->findForEntry($entry) as $allocation) {
            $role = $this->roleOf($allocation->getCharge()->getKind());
            $byRole[$role] = ($byRole[$role] ?? 0) + $allocation->getAmount();
        }
        foreach ($this->donations->findBy(['entry' => $entry]) as $donation) {
            $byRole[Category::ROLE_DONATIONS] = ($byRole[Category::ROLE_DONATIONS] ?? 0) + $donation->getAmount();
        }
        $explained = array_sum($byRole);
        $rest = $entry->getAmount() - $explained;
        if ($entry->getAssignment() === EntryAssignment::Returned && $rest < 0) {
            $byRole[Category::ROLE_BANK_FEES] = $rest;
        }

        $open = $this->openAmountOf($entry);
        if ($open === 0 || $this->bookingsOf($entry) !== []) {
            return [];
        }
        $proposals = [];
        foreach ($byRole as $role => $amount) {
            $category = $this->chart->categoryForRole($organization, $role);
            if ($category !== null && $amount !== 0) {
                $proposals[] = ['category' => $category, 'amount' => $amount];
            }
        }

        return $proposals;
    }

    /**
     * @param list<array{category: Category, sphere: ?string, amount: int, text: string}> $rows
     * @return list<TranslatableMessage>
     */
    public function entryViolations(BankEntry $entry, MoneyAccount $bank, array $rows): array
    {
        $organization = $entry->getOrganization();
        $violations = $this->bookingViolations($organization, $bank, $entry->getBookedOn(), $entry->getAmount(), null, null);
        if (!$bank->isBank()) {
            $violations[] = new TranslatableMessage('association_admin_books.violation_account');
        }
        $sum = 0;
        foreach ($rows as $row) {
            $sum += $row['amount'];
            if ($row['amount'] === 0) {
                $violations[] = new TranslatableMessage('association_admin_books.violation_zero');
            }
        }
        if ($rows === [] || $sum !== $this->openAmountOf($entry)) {
            $violations[] = new TranslatableMessage('association_admin_books.violation_split_sum');
        }

        return $this->distinct($violations);
    }

    /**
     * @param list<array{category: Category, sphere: ?string, amount: int, text: string}> $rows
     * @return list<Booking>
     */
    public function bookEntry(BankEntry $entry, MoneyAccount $bank, array $rows, ?User $actor): array
    {
        $organization = $entry->getOrganization();
        $counterparty = $entry->getCounterpartyName();
        $booked = $this->entityManager->wrapInTransaction(function () use ($entry, $bank, $rows, $actor, $organization, $counterparty): array {
            $booked = [];
            foreach ($rows as $row) {
                $booking = $this->numbered($organization, $bank, $entry->getBookedOn(), $row['amount'], $actor);
                $booking->classify($row['category'], $row['sphere']);
                $booking->setText($row['text'] !== '' ? $row['text'] : $this->entryText($entry));
                $booking->setCounterparty($counterparty);
                $booking->setEntry($entry);
                $booked[] = $booking;
            }
            $this->entityManager->flush();

            return $booked;
        });
        foreach ($booked as $booking) {
            $this->log(BooksChanged::BOOKED, (int) $booking->getId(), $actor, $booking->getVoucherNumber());
        }

        return $booked;
    }

    public function entryText(BankEntry $entry): string
    {
        $remittance = trim((string) $entry->getRemittance());

        return mb_substr($remittance !== '' ? $remittance : (string) $entry->getCounterpartyName(), 0, 191);
    }

    public function bookProposals(BankEntry $entry, ?User $actor): bool
    {
        $bank = $this->chart->bankAccount($entry->getOrganization());
        $proposals = $this->proposals($entry);
        if ($bank === null || $proposals === []) {
            return false;
        }
        $rows = [];
        foreach ($proposals as $proposal) {
            $rows[] = ['category' => $proposal['category'], 'sphere' => null, 'amount' => $proposal['amount'], 'text' => ''];
        }
        if ($this->entryViolations($entry, $bank, $rows) !== []) {
            return false;
        }
        $this->bookEntry($entry, $bank, $rows, $actor);

        return true;
    }

    public function bookAllProposals(Organization $organization, ?User $actor): int
    {
        $count = 0;
        foreach ($this->unbookedEntries($organization) as $entry) {
            if ($this->bookProposals($entry, $actor)) {
                ++$count;
            }
        }

        return $count;
    }

    public function bookAllocation(Allocation $allocation, MoneyAccount $account, ?User $actor): ?Booking
    {
        $charge = $allocation->getCharge();
        $organization = $charge->getOrganization();
        $category = $this->chart->categoryForRole($organization, $this->roleOf($charge->getKind()));
        if (
            $category === null
            || $this->bookingViolations($organization, $account, $allocation->getBookedOn(), $allocation->getAmount(), $category, null) !== []
        ) {
            return null;
        }

        return $this->book(
            $organization,
            $account,
            $allocation->getBookedOn(),
            $allocation->getAmount(),
            $category,
            null,
            $charge->getDescription(),
            $charge->getPayer()->getDisplayName(),
            $actor,
            null,
            $allocation,
        );
    }

    private function numbered(Organization $organization, MoneyAccount $account, DateTimeImmutable $bookedOn, int $amount, ?User $actor): Booking
    {
        $this->connection->fetchOne('SELECT id FROM plg_association_organization WHERE id = ? FOR UPDATE', [(int) $organization->getId()]);
        $year = (int) $bookedOn->format('Y');
        $sequence = $this->bookings->maxSequence($organization, $year) + 1;
        foreach ($this->entityManager->getUnitOfWork()->getScheduledEntityInsertions() as $pending) {
            if ($pending instanceof Booking && $pending->getOrganization() === $organization && $pending->getVoucherYear() === $year) {
                $sequence = max($sequence, $pending->getVoucherSequence() + 1);
            }
        }
        $booking = new Booking($organization, $account, $bookedOn, $amount, $year, $sequence, (string) $actor?->getName(), $this->clock->now());
        $this->entityManager->persist($booking);

        return $booking;
    }

    private function mirror(Organization $organization, Booking $booking, DateTimeImmutable $day, ?User $actor): Booking
    {
        $reversal = $this->numbered($organization, $booking->getAccount(), $day, -$booking->getAmount(), $actor);
        $reversal->classify($booking->getCategory(), $booking->getSphere());
        $reversal->setText($this->translator->trans('association_admin_books.reversal_text', ['%voucher%' => $booking->getVoucherNumber()]) . ' '
            . $booking->getText());
        $reversal->setCounterparty($booking->getCounterparty());
        $reversal->setEntry($booking->getEntry());
        $reversal->setReverses($booking);

        return $reversal;
    }

    /**
     * @param list<TranslatableMessage> $violations
     * @return list<TranslatableMessage>
     */
    private function distinct(array $violations): array
    {
        $unique = [];
        foreach ($violations as $violation) {
            $unique[$violation->getMessage()] = $violation;
        }

        return array_values($unique);
    }

    private function log(string $change, int $id, ?User $actor, ?string $voucher = null): void
    {
        $meta = ['change' => $change, 'id' => $id];
        if ($voucher !== null) {
            $meta['voucher'] = $voucher;
        }
        $this->activity->log(BooksChanged::TYPE, $actor, $meta);
    }

    private function roleOf(ChargeKind $kind): string
    {
        return match ($kind) {
            ChargeKind::Admission => Category::ROLE_FEES,
            ChargeKind::ReturnFee => Category::ROLE_BANK_FEES,
            default => Category::ROLE_DUES,
        };
    }
}
