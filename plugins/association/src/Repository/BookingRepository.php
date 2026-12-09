<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\Booking;
use Plugin\Association\Entity\Category;
use Plugin\Association\Entity\MoneyAccount;
use Plugin\Association\Entity\Organization;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Booking>
 */
class BookingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Booking::class);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?Booking
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    /**
     * @return list<Booking>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['bookedOn' => 'ASC', 'id' => 'ASC']);
    }

    /**
     * @return list<Booking>
     */
    public function findInRange(
        Organization $organization,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $through,
        ?MoneyAccount $account = null,
        ?Category $category = null,
        ?string $sphere = null,
    ): array {
        $qb = $this
            ->createQueryBuilder('b')
            ->where('b.organization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('b.bookedOn', SortDirection::Ascending)
            ->addOrderBy('b.id', SortDirection::Ascending);
        if ($from !== null) {
            $qb->andWhere('b.bookedOn >= :from')->setParameter('from', $from->setTime(0, 0));
        }
        if ($through !== null) {
            $qb->andWhere('b.bookedOn <= :through')->setParameter('through', $through->setTime(0, 0));
        }
        if ($account !== null) {
            $qb->andWhere('b.account = :account')->setParameter('account', $account);
        }
        if ($category !== null) {
            $qb->andWhere('b.category = :category')->setParameter('category', $category);
        }
        if ($sphere !== null) {
            $qb->andWhere('b.sphere = :sphere')->setParameter('sphere', $sphere);
        }

        /** @var list<Booking> */
        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<Booking> ordered by id, the order the closing checksum reads
     */
    public function findForClosing(Organization $organization, ?DateTimeImmutable $after, DateTimeImmutable $through): array
    {
        $qb = $this
            ->createQueryBuilder('b')
            ->where('b.organization = :organization')
            ->andWhere('b.bookedOn <= :through')
            ->setParameter('organization', $organization)
            ->setParameter('through', $through->setTime(0, 0))
            ->orderBy('b.id', SortDirection::Ascending);
        if ($after !== null) {
            $qb->andWhere('b.bookedOn > :after')->setParameter('after', $after->setTime(0, 0));
        }

        /** @var list<Booking> */
        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<Booking>
     */
    public function findForEntry(BankEntry $entry): array
    {
        return $this->findBy(['entry' => $entry], ['id' => 'ASC']);
    }

    /**
     * @return array<int, int> bank entry id => booked sum
     */
    public function sumsByEntry(Organization $organization): array
    {
        $rows = $this
            ->createQueryBuilder('b')
            ->select('IDENTITY(b.entry) AS entry', 'SUM(b.amount) AS total')
            ->where('b.organization = :organization')
            ->andWhere('b.entry IS NOT NULL')
            ->setParameter('organization', $organization)
            ->groupBy('b.entry')
            ->getQuery()
            ->getArrayResult();
        $sums = [];
        foreach ($rows as $row) {
            $sums[(int) $row['entry']] = (int) $row['total'];
        }

        return $sums;
    }

    public function balanceBefore(MoneyAccount $account, DateTimeImmutable $day): int
    {
        $opening = $account->getOpeningOn() <= $day->setTime(0, 0) ? $account->getOpeningBalance() : 0;

        return $opening
        + (int) $this
            ->createQueryBuilder('b')
            ->select('COALESCE(SUM(b.amount), 0)')
            ->where('b.account = :account')
            ->andWhere('b.bookedOn < :day')
            ->setParameter('account', $account)
            ->setParameter('day', $day->setTime(0, 0))
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function finalBalance(MoneyAccount $account): int
    {
        return $account->getOpeningBalance()
        + (int) $this
            ->createQueryBuilder('b')
            ->select('COALESCE(SUM(b.amount), 0)')
            ->where('b.account = :account')
            ->setParameter('account', $account)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function balanceThrough(MoneyAccount $account, DateTimeImmutable $day): int
    {
        return $this->balanceBefore($account, $day->setTime(0, 0)->modify('+1 day'));
    }

    public function maxSequence(Organization $organization, int $year): int
    {
        return (int) $this
            ->createQueryBuilder('b')
            ->select('COALESCE(MAX(b.voucherSequence), 0)')
            ->where('b.organization = :organization')
            ->andWhere('b.voucherYear = :year')
            ->setParameter('organization', $organization)
            ->setParameter('year', $year)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findReversalOf(Booking $booking): ?Booking
    {
        return $this->findOneBy(['reverses' => $booking]);
    }

    public function countForCategory(Category $category): int
    {
        return $this->count(['category' => $category]);
    }

    public function countForAccount(MoneyAccount $account): int
    {
        return $this->count(['account' => $account]);
    }
}
