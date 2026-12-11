<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Plugin\Association\Activity\Messages\BooksChanged;
use Plugin\Association\Books\RetentionClass;
use Plugin\Association\Entity\Allowance;
use Plugin\Association\Entity\AllowanceDeclaration;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\BankStatement;
use Plugin\Association\Entity\Booking;
use Plugin\Association\Entity\BooksExport;
use Plugin\Association\Entity\CashCount;
use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\Closing;
use Plugin\Association\Entity\Collection;
use Plugin\Association\Entity\Contact;
use Plugin\Association\Entity\Donation;
use Plugin\Association\Entity\HoldReason;
use Plugin\Association\Entity\Notice;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Receipt;
use Plugin\Association\Entity\Report;
use Plugin\Association\Entity\ReserveMovement;
use Plugin\Association\Entity\RetentionHold;
use Plugin\Association\Entity\Voucher;
use Plugin\Association\Repository\OrganizationRepository;
use Plugin\Association\Repository\RetentionHoldRepository;
use Symfony\Component\Clock\ClockInterface;

readonly class RetentionService
{
    private const array DOCUMENTS = [
        RetentionClass::BOOKS => [
            [Booking::class,         'bookedOn',        'organization'],
            [Closing::class,         'closedThrough',   'organization'],
            [Report::class,          'rangeEnd',        'organization'],
            [CashCount::class,       'countedOn',       'account.organization'],
            [Allowance::class,       'paidOn',          'organization'],
            [Receipt::class,         'issuedOn',        'organization'],
            [Donation::class,        'receivedOn',      'organization'],
            [Charge::class,          'dueOn',           'organization'],
            [ReserveMovement::class, 'fiscalYearStart', 'reserve.organization'],
            [BooksExport::class,     'rangeEnd',        'organization'],
        ],
        RetentionClass::VOUCHERS => [
            [Voucher::class,              'booking.bookedOn', 'booking.organization'],
            [BankEntry::class,            'bookedOn',         'organization'],
            [BankStatement::class,        'toOn',             'organization'],
            [AllowanceDeclaration::class, 'createdAt',        'organization'],
            [Collection::class,           'dueOn',            'organization'],
        ],
        RetentionClass::LETTERS => [
            [Notice::class, 'dueOn', 'organization'],
        ],
    ];

    public function __construct(
        private OrganizationRepository $organizations,
        private RetentionHoldRepository $holds,
        private BylawsService $bylaws,
        private LegalValues $legalValues,
        private VoucherService $vouchers,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    /**
     * @return array<string, int> retention class => years, as the law reads today
     */
    public function periods(Organization $organization): array
    {
        $periods = [];
        foreach ($this->bylaws->rulebook($organization)->retentionPeriods() as $class => $legalKey) {
            $value = $this->legalValues->valueOn($organization->getJurisdiction(), $legalKey, $this->today());
            if ($value !== null) {
                $periods[$class] = $value->value;
            }
        }

        return $periods;
    }

    /**
     * @return list<RetentionHold>
     */
    public function holds(Organization $organization): array
    {
        return $this->holds->findForOrganization($organization);
    }

    public function addHold(Organization $organization, int $year, HoldReason $reason, ?string $note, ?User $actor): void
    {
        $this->entityManager->persist(new RetentionHold($organization, $year, $reason, $note, (string) $actor?->getName(), $this->clock->now()));
        $this->entityManager->flush();
        $this->activity->log(BooksChanged::TYPE, $actor, ['change' => BooksChanged::HOLD_CHANGED, 'count' => $year]);
    }

    public function findHold(Organization $organization, int $id): ?RetentionHold
    {
        return $this->holds->findOneOfOrganization($organization, $id);
    }

    public function liftHold(RetentionHold $hold, ?User $actor): void
    {
        $year = $hold->getYear();
        $this->entityManager->remove($hold);
        $this->entityManager->flush();
        $this->activity->log(BooksChanged::TYPE, $actor, ['change' => BooksChanged::HOLD_CHANGED, 'count' => $year]);
    }

    public function cutoff(Organization $organization, int $years): ?DateTimeImmutable
    {
        $rulebook = $this->bylaws->rulebook($organization);
        $today = $this->today();
        $year = (int) $today->format('Y');
        while ($year > 1900) {
            $documentDay = new DateTimeImmutable(sprintf('%d-12-31', $year));
            if ($rulebook->retentionEndsOn($documentDay, $years) < $today) {
                return $documentDay;
            }
            --$year;
        }

        return null;
    }

    /**
     * @return array<string, array{years: int, cutoff: ?DateTimeImmutable, due: int}>
     */
    public function preview(Organization $organization): array
    {
        $preview = [];
        foreach ($this->periods($organization) as $class => $years) {
            $cutoff = $this->cutoff($organization, $years);
            $due = 0;
            foreach (self::DOCUMENTS[$class] ?? [] as [$entity, $dateField, $organizationPath]) {
                $due += count($this->dueIds($organization, $entity, $dateField, $organizationPath, $cutoff));
            }
            $preview[$class] = ['years' => $years, 'cutoff' => $cutoff, 'due' => $due];
        }

        return $preview;
    }

    public function runAll(): int
    {
        $total = 0;
        foreach ($this->organizations->findAll() as $organization) {
            $total += array_sum($this->run($organization, null));
        }

        return $total;
    }

    /**
     * @return array<string, int> retention class => deleted rows
     */
    public function run(Organization $organization, ?User $actor): array
    {
        $deleted = [];
        $order = [RetentionClass::LETTERS, RetentionClass::VOUCHERS, RetentionClass::BOOKS];
        $periods = $this->periods($organization);
        foreach ($order as $class) {
            if (!isset($periods[$class])) {
                continue;
            }
            $cutoff = $this->cutoff($organization, $periods[$class]);
            $deleted[$class] = 0;
            foreach (self::DOCUMENTS[$class] as [$entity, $dateField, $organizationPath]) {
                $ids = $this->dueIds($organization, $entity, $dateField, $organizationPath, $cutoff);
                if ($ids === []) {
                    continue;
                }
                $this->beforeDelete($entity, $ids);
                $this->entityManager
                    ->createQueryBuilder()
                    ->delete($entity, 'd')
                    ->where('d.id IN (:ids)')
                    ->setParameter('ids', $ids)
                    ->getQuery()
                    ->execute();
                $deleted[$class] += count($ids);
            }
        }
        $deleted['contacts'] = $this->deleteUnusedContacts($organization, $periods[RetentionClass::BOOKS] ?? null);
        if (array_sum($deleted) > 0) {
            $this->activity->log(BooksChanged::TYPE, $actor, ['change' => BooksChanged::RETENTION_RUN, 'count' => array_sum($deleted)]);
        }

        return $deleted;
    }

    /**
     * @param class-string $entity
     * @return list<int>
     */
    private function dueIds(Organization $organization, string $entity, string $dateField, string $organizationPath, ?DateTimeImmutable $cutoff): array
    {
        if ($cutoff === null) {
            return [];
        }
        $qb = $this->entityManager->createQueryBuilder()->from($entity, 'd');
        $dateExpression = $this->join($qb, 'd', $dateField);
        $organizationExpression = $this->join($qb, 'd', $organizationPath);
        $qb
            ->select('d.id AS id', $dateExpression . ' AS day')
            ->where($organizationExpression . ' = :organization')
            ->andWhere($dateExpression . ' <= :cutoff')
            ->setParameter('organization', $organization)
            ->setParameter('cutoff', $entity === AllowanceDeclaration::class ? $cutoff->setTime(23, 59, 59) : $cutoff);
        $held = [];
        foreach ($this->holds($organization) as $hold) {
            $held[$hold->getYear()] = true;
        }
        $ids = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $day = $row['day'];
            $year = $day instanceof DateTimeImmutable ? (int) $day->format('Y') : 0;
            if (!isset($held[$year])) {
                $ids[] = (int) $row['id'];
            }
        }

        return $ids;
    }

    private function join(QueryBuilder $qb, string $alias, string $path): string
    {
        $parts = explode('.', $path);
        $field = array_pop($parts);
        $current = $alias;
        foreach ($parts as $association) {
            $next = $current . '_' . $association;
            if (!in_array($next, $qb->getAllAliases(), true)) {
                $qb->join($current . '.' . $association, $next);
            }
            $current = $next;
        }

        return $current . '.' . $field;
    }

    /**
     * @param class-string $entity
     * @param list<int> $ids
     */
    private function beforeDelete(string $entity, array $ids): void
    {
        if ($entity === Voucher::class) {
            foreach ($this->entityManager->getRepository(Voucher::class)->findBy(['id' => $ids]) as $voucher) {
                $this->vouchers->deleteFile($voucher);
            }

            return;
        }
        if ($entity !== Booking::class) {
            return;
        }
        foreach ($this->entityManager->getRepository(Voucher::class)->findBy(['booking' => $ids]) as $voucher) {
            $this->vouchers->deleteFile($voucher);
        }
        $folded = [];
        foreach ($this->entityManager->getRepository(Booking::class)->findBy(['id' => $ids]) as $booking) {
            $account = $booking->getAccount();
            $id = (int) $account->getId();
            $folded[$id] ??= ['account' => $account, 'amount' => 0, 'last' => $account->getOpeningOn()];
            $folded[$id]['amount'] += $booking->getAmount();
            if ($booking->getBookedOn() >= $folded[$id]['last']) {
                $folded[$id]['last'] = $booking->getBookedOn();
            }
        }
        foreach ($folded as ['account' => $account, 'amount' => $amount, 'last' => $last]) {
            $account->setOpeningBalance($account->getOpeningBalance() + $amount);
            $account->setOpeningOn($last->modify('+1 day'));
        }
        $this->entityManager->flush();
    }

    private function deleteUnusedContacts(Organization $organization, ?int $years): int
    {
        if ($years === null) {
            return 0;
        }
        $cutoff = $this->cutoff($organization, $years);
        if ($cutoff === null) {
            return 0;
        }
        $deleted = 0;
        foreach ($this->entityManager->getRepository(Contact::class)->findBy(['organization' => $organization]) as $contact) {
            if ($contact->getCreatedAt() > $cutoff->setTime(23, 59, 59)) {
                continue;
            }
            $used =
                $this->entityManager->getRepository(Donation::class)->count(['contact' => $contact])
                + $this->entityManager->getRepository(Receipt::class)->count(['contact' => $contact])
                + $this->entityManager->getRepository(Allowance::class)->count(['contact' => $contact])
                + $this->entityManager->getRepository(AllowanceDeclaration::class)->count(['contact' => $contact]);
            if ($used === 0) {
                $this->entityManager->remove($contact);
                ++$deleted;
            }
        }
        $this->entityManager->flush();

        return $deleted;
    }
}
