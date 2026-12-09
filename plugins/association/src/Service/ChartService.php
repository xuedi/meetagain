<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\BooksChanged;
use Plugin\Association\Books\FiscalYear;
use Plugin\Association\Entity\Category;
use Plugin\Association\Entity\CategoryDirection;
use Plugin\Association\Entity\MoneyAccount;
use Plugin\Association\Entity\MoneyAccountKind;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\BankEntryRepository;
use Plugin\Association\Repository\BookingRepository;
use Plugin\Association\Repository\CategoryRepository;
use Plugin\Association\Repository\MoneyAccountRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class ChartService
{
    public function __construct(
        private BookingRepository $bookings,
        private CategoryRepository $categories,
        private MoneyAccountRepository $accounts,
        private BankEntryRepository $entries,
        private BylawsService $bylaws,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
    ) {}

    public function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    public function setUp(Organization $organization, ?string $locale = null): void
    {
        $changed = false;
        if ($this->categories->findForOrganization($organization) === []) {
            foreach ($this->bylaws->rulebook($organization)->defaultCategories() as $position => $default) {
                $category = new Category(
                    $organization,
                    $this->translator->trans($default->nameKey, [], null, $locale),
                    $default->direction,
                    $default->sphere,
                    $this->clock->now(),
                );
                $category->setRole($default->role);
                $category->setExportAccount($default->account);
                $category->setPosition($position);
                $this->entityManager->persist($category);
            }
            $changed = true;
        }
        if ($this->accounts->findForOrganization($organization) === []) {
            $openingOn = $this->firstEntryDay($organization) ?? $this->fiscalYear($organization, $this->today())->start;
            $bank = new MoneyAccount(
                $organization,
                MoneyAccountKind::Bank,
                $this->translator->trans('association_admin_books.default_bank_account', [], null, $locale),
                $openingOn,
                $this->clock->now(),
            );
            $bank->setIban($organization->getIban());
            $this->entityManager->persist($bank);
            $cash = new MoneyAccount(
                $organization,
                MoneyAccountKind::Cash,
                $this->translator->trans('association_admin_books.default_cash_account', [], null, $locale),
                $openingOn,
                $this->clock->now(),
            );
            $cash->setPosition(1);
            $this->entityManager->persist($cash);
            $changed = true;
        }
        if ($changed) {
            $this->entityManager->flush();
        }
    }

    public function fiscalYear(Organization $organization, DateTimeImmutable $day): FiscalYear
    {
        $parameters = $this->bylaws->parametersInForceOn($organization, $day);

        return FiscalYear::containing($day, $parameters->businessYearStartMonth, $parameters->businessYearStartDay);
    }

    public function shortYear(Organization $organization, FiscalYear $year): bool
    {
        $atStart = $this->bylaws->parametersInForceOn($organization, $year->start);
        $atEnd = $this->bylaws->parametersInForceOn($organization, $year->end);

        return $atStart->businessYearStartMonth !== $atEnd->businessYearStartMonth || $atStart->businessYearStartDay !== $atEnd->businessYearStartDay;
    }

    /**
     * @return list<string>
     */
    public function spheres(Organization $organization): array
    {
        return $this->bylaws->rulebook($organization)->spheres();
    }

    /**
     * @return list<MoneyAccount>
     */
    public function accounts(Organization $organization): array
    {
        return $this->accounts->findForOrganization($organization);
    }

    /**
     * @return list<MoneyAccount>
     */
    public function openAccounts(Organization $organization): array
    {
        return array_values(array_filter($this->accounts($organization), static fn(MoneyAccount $account): bool => $account->isOpen()));
    }

    /**
     * @return list<MoneyAccount>
     */
    public function cashAccounts(Organization $organization): array
    {
        return array_values(array_filter($this->openAccounts($organization), static fn(MoneyAccount $account): bool => !$account->isBank()));
    }

    public function findAccount(Organization $organization, int $id): ?MoneyAccount
    {
        return $this->accounts->findOneOfOrganization($organization, $id);
    }

    public function bankAccount(Organization $organization): ?MoneyAccount
    {
        foreach ($this->accounts($organization) as $account) {
            if ($account->isBank() && !$account->isArchived()) {
                return $account;
            }
        }

        return null;
    }

    public function mainCash(Organization $organization): ?MoneyAccount
    {
        foreach ($this->openAccounts($organization) as $account) {
            if (!$account->isBank() && !$account->isEventBox()) {
                return $account;
            }
        }

        return null;
    }

    public function draftAccount(Organization $organization, MoneyAccountKind $kind): MoneyAccount
    {
        $openingOn = $this->fiscalYear($organization, $this->today())->start;
        $closedThrough = $organization->getBooksClosedThrough();
        if ($closedThrough !== null && $closedThrough >= $openingOn) {
            $openingOn = $closedThrough->modify('+1 day');
        }

        return new MoneyAccount($organization, $kind, '', $openingOn, $this->clock->now());
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function openingViolations(MoneyAccount $account, int $balanceBefore, DateTimeImmutable $openingBefore): array
    {
        $closedThrough = $account->getOrganization()->getBooksClosedThrough();
        $movedDay = $account->getOpeningOn()->format('Y-m-d') !== $openingBefore->format('Y-m-d');
        $changed = $account->getId() === null || $account->getOpeningBalance() !== $balanceBefore || $movedDay;
        if (!$changed || $account->getOpeningBalance() === 0 || $closedThrough === null || $account->getOpeningOn() > $closedThrough) {
            return [];
        }

        return [new TranslatableMessage('association_admin_books.violation_opening_closed', ['%date%' => $closedThrough->format('Y-m-d')])];
    }

    public function saveAccount(MoneyAccount $account, ?User $actor): void
    {
        $this->entityManager->persist($account);
        $this->entityManager->flush();
        $this->log(BooksChanged::ACCOUNT_SAVED, (int) $account->getId(), $actor);
    }

    public function isAccountInUse(MoneyAccount $account): bool
    {
        return $account->getId() !== null && $this->bookings->countForAccount($account) > 0;
    }

    /**
     * @return list<Category>
     */
    public function categories(Organization $organization): array
    {
        return $this->categories->findForOrganization($organization);
    }

    /**
     * @return list<Category>
     */
    public function activeCategories(Organization $organization): array
    {
        return array_values(array_filter($this->categories($organization), static fn(Category $category): bool => !$category->isArchived()));
    }

    public function findCategory(Organization $organization, int $id): ?Category
    {
        return $this->categories->findOneOfOrganization($organization, $id);
    }

    public function categoryForRole(Organization $organization, string $role): ?Category
    {
        foreach ($this->activeCategories($organization) as $category) {
            if ($category->getRole() === $role) {
                return $category;
            }
        }

        return null;
    }

    public function draftCategory(Organization $organization): Category
    {
        $spheres = $this->spheres($organization);

        return new Category($organization, '', CategoryDirection::Expense, $spheres[0] ?? '', $this->clock->now());
    }

    public function isCategoryInUse(Category $category): bool
    {
        return $category->getId() !== null && $this->bookings->countForCategory($category) > 0;
    }

    public function saveCategory(Category $category, ?User $actor): void
    {
        $this->entityManager->persist($category);
        $this->entityManager->flush();
        $this->log(BooksChanged::CATEGORY_SAVED, (int) $category->getId(), $actor);
    }

    public function hasClosedBookings(MoneyAccount|Category $subject): bool
    {
        $organization = $subject->getOrganization();
        $through = $organization->getBooksClosedThrough();
        if ($through === null || $subject->getId() === null) {
            return false;
        }
        $criteria = $subject instanceof MoneyAccount ? ['account' => $subject] : ['category' => $subject];
        foreach ($this->bookings->findBy($criteria) as $booking) {
            if ($booking->getBookedOn() <= $through) {
                return true;
            }
        }

        return false;
    }

    private function firstEntryDay(Organization $organization): ?DateTimeImmutable
    {
        $first = null;
        foreach ($this->entries->findForOrganization($organization) as $entry) {
            if ($first === null || $entry->getBookedOn() < $first) {
                $first = $entry->getBookedOn();
            }
        }

        return $first;
    }

    private function log(string $change, int $id, ?User $actor): void
    {
        $this->activity->log(BooksChanged::TYPE, $actor, ['change' => $change, 'id' => $id]);
    }
}
