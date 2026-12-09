<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\Event;
use App\Entity\User;
use App\Filter\Event\EventFilterService;
use App\Repository\EventRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\BooksChanged;
use Plugin\Association\Entity\CashCount;
use Plugin\Association\Entity\Category;
use Plugin\Association\Entity\MoneyAccount;
use Plugin\Association\Entity\MoneyAccountKind;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\CashCountRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class CashService
{
    public const array DENOMINATIONS = [50_000, 20_000, 10_000, 5_000, 2_000, 1_000, 500, 200, 100, 50, 20, 10, 5, 2, 1];
    private const int EVENT_CHOICES = 100;
    private const string EVENTS_BACK = '-60 days';
    private const string EVENTS_AHEAD = '+60 days';

    public function __construct(
        private BooksService $books,
        private ChartService $chart,
        private CashCountRepository $counts,
        private EventRepository $events,
        private EventFilterService $eventFilter,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
    ) {}

    /**
     * @return array<string, int> label => event id, around today, latest first
     */
    public function eventChoices(string $locale): array
    {
        $today = $this->clock->now()->setTime(0, 0);
        $eventIds = $this->eventFilter->getEventIdFilter()->getEventIds();

        return $this->events->getOccurrenceChoices(
            $locale,
            $eventIds,
            self::EVENT_CHOICES,
            $today->modify(self::EVENTS_BACK),
            $today->modify(self::EVENTS_AHEAD),
        );
    }

    public function findEvent(string $locale, int $id): ?Event
    {
        if (!in_array($id, $this->eventChoices($locale), true)) {
            return null;
        }

        return $this->events->find($id);
    }

    /**
     * @return list<CashCount>
     */
    public function countsOf(MoneyAccount $account): array
    {
        return $this->counts->findForAccount($account);
    }

    /**
     * @return list<CashCount>
     */
    public function all(Organization $organization): array
    {
        return $this->counts->findForOrganization($organization);
    }

    /**
     * @return list<MoneyAccount>
     */
    public function openBoxes(Organization $organization, ?DateTimeImmutable $through = null): array
    {
        $boxes = [];
        foreach ($this->chart->accounts($organization) as $account) {
            $isOpenBox = $account->isEventBox() && $account->getClosedOn() === null;
            if ($isOpenBox && ($through === null || $account->getOpeningOn() <= $through)) {
                $boxes[] = $account;
            }
        }

        return $boxes;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function openViolations(Organization $organization, ?MoneyAccount $source, DateTimeImmutable $day, int $float): array
    {
        if ($float < 0) {
            return [new TranslatableMessage('association_admin_books.violation_zero')];
        }
        if ($float === 0) {
            return (
                $organization->isBooksClosedOn($day)
                    ? [new TranslatableMessage('association_admin_books.violation_closed', [
                        '%date%' => $organization->getBooksClosedThrough()?->format('Y-m-d') ?? '',
                    ])] : []
            );
        }
        if ($source === null) {
            return [new TranslatableMessage('association_admin_books.violation_account')];
        }

        return $this->books->bookingViolations($organization, $source, $day, -$float, null, null);
    }

    public function openBox(
        Organization $organization,
        Event $event,
        string $name,
        ?MoneyAccount $source,
        DateTimeImmutable $day,
        int $float,
        ?User $actor,
    ): MoneyAccount {
        $box = new MoneyAccount($organization, MoneyAccountKind::Cash, $name, $day, $this->clock->now());
        $box->setEvent($event);
        $box->setPosition(100);
        $this->entityManager->persist($box);
        $this->entityManager->flush();
        if ($float > 0 && $source !== null) {
            $this->books->transfer(
                $organization,
                $source,
                $box,
                $day,
                $float,
                $this->translator->trans('association_admin_books.text_float', ['%name%' => $name]),
                $actor,
            );
        }
        $this->activity->log(BooksChanged::TYPE, $actor, ['change' => BooksChanged::BOX_OPENED, 'id' => (int) $box->getId()]);

        return $box;
    }

    /**
     * @param array<int|string, int> $pieces denomination => pieces
     */
    public function total(array $pieces): int
    {
        $total = 0;
        foreach ($pieces as $denomination => $count) {
            $total += (int) $denomination * max(0, $count);
        }

        return $total;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function countViolations(MoneyAccount $account, DateTimeImmutable $day): array
    {
        if ($account->isBank() || !$account->isOpen()) {
            return [new TranslatableMessage('association_admin_books.violation_account')];
        }
        $organization = $account->getOrganization();
        $violations = $this->books->bookingViolations($organization, $account, $day, 1, null, null);
        if ($this->chart->categoryForRole($organization, Category::ROLE_CASH_DIFFERENCE) === null) {
            $violations[] = new TranslatableMessage('association_admin_books.violation_no_difference_category');
        }

        return $violations;
    }

    /**
     * @param array<int|string, int> $pieces
     */
    public function count(MoneyAccount $account, DateTimeImmutable $day, array $pieces, string $countedBy, ?string $witness, ?User $actor): CashCount
    {
        $pieces = array_filter($pieces, static fn(int $count): bool => $count > 0);
        $counted = $this->total($pieces);
        $balance = $this->books->balanceThrough($account, $day);
        $count = new CashCount($account, $day, $pieces, $counted, $balance, $countedBy, $witness, $this->clock->now());
        $this->entityManager->persist($count);
        if ($counted !== $balance) {
            $organization = $account->getOrganization();
            $category = $this->chart->categoryForRole($organization, Category::ROLE_CASH_DIFFERENCE);
            if ($category !== null) {
                $difference = $this->books->book(
                    $organization,
                    $account,
                    $day,
                    $counted - $balance,
                    $category,
                    null,
                    $this->translator->trans('association_admin_books.text_cash_difference', ['%name%' => $account->getName()]),
                    null,
                    $actor,
                );
                $count->setDifference($difference);
            }
        }
        $count->seal($this->checksum($count));
        $this->entityManager->flush();
        $this->activity->log(BooksChanged::TYPE, $actor, ['change' => BooksChanged::CASH_COUNTED, 'id' => (int) $count->getId()]);

        return $count;
    }

    public function checksum(CashCount $count): string
    {
        $pieces = $count->getDenominations();
        ksort($pieces);

        return hash(
            'sha256',
            (string) json_encode([
                $count->getAccount()->getName(),
                $count->getCountedOn()->format('Y-m-d'),
                $pieces,
                $count->getCounted(),
                $count->getBookBalance(),
                $count->getCountedBy(),
                $count->getWitness(),
            ], JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function closeViolations(MoneyAccount $box, ?MoneyAccount $target, DateTimeImmutable $day): array
    {
        $violations = $this->countViolations($box, $day);
        if (!$box->isEventBox()) {
            $violations[] = new TranslatableMessage('association_admin_books.violation_account');
        }
        if ($target === null || $target === $box || !$target->isOpen()) {
            $violations[] = new TranslatableMessage('association_admin_books.violation_account');
        }

        return $violations;
    }

    /**
     * @param array<int|string, int> $pieces
     */
    public function closeBox(
        MoneyAccount $box,
        MoneyAccount $target,
        DateTimeImmutable $day,
        array $pieces,
        string $countedBy,
        ?string $witness,
        ?User $actor,
    ): CashCount {
        $count = $this->count($box, $day, $pieces, $countedBy, $witness, $actor);
        if ($count->getCounted() > 0) {
            $this->books->transfer(
                $box->getOrganization(),
                $box,
                $target,
                $day,
                $count->getCounted(),
                $this->translator->trans('association_admin_books.text_takings', ['%name%' => $box->getName()]),
                $actor,
            );
        }
        $box->setClosedOn($day);
        $this->entityManager->flush();
        $this->activity->log(BooksChanged::TYPE, $actor, ['change' => BooksChanged::BOX_CLOSED, 'id' => (int) $box->getId()]);

        return $count;
    }
}
