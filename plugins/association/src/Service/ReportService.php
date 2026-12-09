<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\BooksChanged;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\AuditConfirmation;
use Plugin\Association\Entity\Category;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Report;
use Plugin\Association\Entity\ReportKind;
use Plugin\Association\Jurisdiction\LegalValue;
use Plugin\Association\Repository\AuditConfirmationRepository;
use Plugin\Association\Repository\BookingRepository;
use Plugin\Association\Repository\ReportRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;

readonly class ReportService
{
    public const int WARN_PERCENT = 80;

    private const array TEMPLATES = [
        'accounts' => '@Association/books/accounts.html.twig',
        'treasurer' => '@Association/books/treasurer.html.twig',
        'audit' => '@Association/books/audit.html.twig',
        'timely_use' => '@Association/books/timely_use.html.twig',
    ];

    public function __construct(
        private ReportRepository $reports,
        private AuditConfirmationRepository $confirmations,
        private BookingRepository $bookings,
        private BooksService $books,
        private ChartService $chart,
        private BylawsService $bylaws,
        private OfficeService $offices,
        private LegalValues $legalValues,
        private TimelyUseService $timelyUse,
        private Environment $twig,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * @return list<Report>
     */
    public function all(Organization $organization): array
    {
        return $this->reports->findForOrganization($organization);
    }

    public function find(Organization $organization, int $id): ?Report
    {
        return $this->reports->findOneOfOrganization($organization, $id);
    }

    /**
     * @return list<Report>
     */
    public function forAssembly(Assembly $assembly): array
    {
        return array_values(array_filter(
            $this->reports->findBy(['assembly' => $assembly], ['kind' => 'ASC', 'id' => 'ASC']),
            static fn(Report $report): bool => $report->isFrozen(),
        ));
    }

    /**
     * @return list<Report> issued reports attached to an assembly of the members, newest first
     */
    public function forMembers(Organization $organization): array
    {
        $reports = [];
        foreach ($this->all($organization) as $report) {
            $assembly = $report->getAssembly();
            if ($report->isFrozen() && $assembly !== null && !$assembly->isBoard()) {
                $reports[] = $report;
            }
        }

        return $reports;
    }

    /**
     * @return array{spheres: array<string, array{income: list<array{category: Category, amount: int}>, expense: list<array{category: Category, amount: int}>, incomeTotal: int, expenseTotal: int, result: int}>, incomeTotal: int, expenseTotal: int, result: int}
     */
    public function accounts(Organization $organization, DateTimeImmutable $from, DateTimeImmutable $through): array
    {
        $spheres = [];
        foreach ($this->chart->spheres($organization) as $sphere) {
            $spheres[$sphere] = ['income' => [], 'expense' => [], 'incomeTotal' => 0, 'expenseTotal' => 0, 'result' => 0];
        }
        $sums = $this->sumsByCategory($organization, $from, $through);
        foreach ($sums as ['category' => $category, 'sphere' => $sphere, 'amount' => $amount]) {
            if (!isset($spheres[$sphere])) {
                $spheres[$sphere] = ['income' => [], 'expense' => [], 'incomeTotal' => 0, 'expenseTotal' => 0, 'result' => 0];
            }
            if ($category->isIncome()) {
                $spheres[$sphere]['income'][] = ['category' => $category, 'amount' => $amount];
                $spheres[$sphere]['incomeTotal'] += $amount;
            } else {
                $spheres[$sphere]['expense'][] = ['category' => $category, 'amount' => -$amount];
                $spheres[$sphere]['expenseTotal'] -= $amount;
            }
            $spheres[$sphere]['result'] += $amount;
        }
        $income = 0;
        $expense = 0;
        foreach ($spheres as $row) {
            $income += $row['incomeTotal'];
            $expense += $row['expenseTotal'];
        }

        return ['spheres' => $spheres, 'incomeTotal' => $income, 'expenseTotal' => $expense, 'result' => $income - $expense];
    }

    /**
     * @return array{accounts: list<array{name: string, opening: int, income: int, expense: int, transfers: int, closing: int}>, income: list<array{name: string, amount: int}>, expense: list<array{name: string, amount: int}>, incomeTotal: int, expenseTotal: int, result: int, openingTotal: int, closingTotal: int}
     */
    public function treasurer(Organization $organization, DateTimeImmutable $from, DateTimeImmutable $through): array
    {
        $accounts = [];
        $openingTotal = 0;
        $closingTotal = 0;
        foreach ($this->chart->accounts($organization) as $account) {
            if ($account->getOpeningOn() > $through) {
                continue;
            }
            $opening = $this->books->balanceBefore($account, $from);
            $closing = $this->books->balanceThrough($account, $through);
            $row = ['name' => $account->getName(), 'opening' => $opening, 'income' => 0, 'expense' => 0, 'transfers' => 0, 'closing' => $closing];
            foreach ($this->bookings->findInRange($organization, $from, $through, $account) as $booking) {
                if ($booking->isTransfer()) {
                    $row['transfers'] += $booking->getAmount();
                } elseif ($booking->getCategory()?->isIncome() === true) {
                    $row['income'] += $booking->getAmount();
                } else {
                    $row['expense'] -= $booking->getAmount();
                }
            }
            $isEmpty = $opening === 0 && $closing === 0 && $row['income'] === 0 && $row['expense'] === 0 && $row['transfers'] === 0;
            if (!$isEmpty) {
                $accounts[] = $row;
                $openingTotal += $opening;
                $closingTotal += $closing;
            }
        }
        $income = [];
        $expense = [];
        foreach ($this->sumsByCategory($organization, $from, $through, false) as ['category' => $category, 'amount' => $amount]) {
            if ($category->isIncome()) {
                $income[] = ['name' => $category->getName(), 'amount' => $amount];
            } else {
                $expense[] = ['name' => $category->getName(), 'amount' => -$amount];
            }
        }
        $incomeTotal = 0;
        foreach ($income as $row) {
            $incomeTotal += $row['amount'];
        }
        $expenseTotal = 0;
        foreach ($expense as $row) {
            $expenseTotal += $row['amount'];
        }

        return [
            'accounts' => $accounts,
            'income' => $income,
            'expense' => $expense,
            'incomeTotal' => $incomeTotal,
            'expenseTotal' => $expenseTotal,
            'result' => $incomeTotal - $expenseTotal,
            'openingTotal' => $openingTotal,
            'closingTotal' => $closingTotal,
        ];
    }

    /**
     * @return list<array{key: string, year: int, amount: int, limit: ?LegalValue, percent: ?int, state: string}>
     */
    public function counters(Organization $organization, DateTimeImmutable $day): array
    {
        $jurisdiction = $organization->getJurisdiction();
        $rows = [];
        foreach ($this->bylaws->rulebook($organization)->counters() as $counter) {
            $year = (int) $day->format('Y') - ($counter->priorYear ? 1 : 0);
            $from = new DateTimeImmutable(sprintf('%d-01-01', $year));
            $through = new DateTimeImmutable(sprintf('%d-12-31', $year));
            $amount = $this->income($organization, $from, $through, $counter->spheres);
            $limit = $this->legalValues->valueOn($jurisdiction, $counter->legalKey, $from);
            $percent = $limit === null || $limit->value === 0 ? null : intdiv($amount * 100, $limit->value);
            $state = 'ok';
            if ($percent !== null && $amount > (int) $limit?->value) {
                $state = 'over';
            } elseif ($percent !== null && $percent >= self::WARN_PERCENT) {
                $state = 'warn';
            }
            $rows[] = ['key' => $counter->key, 'year' => $year, 'amount' => $amount, 'limit' => $limit, 'percent' => $percent, 'state' => $state];
        }

        return $rows;
    }

    /**
     * @param list<string>|null $spheres null for every sphere
     */
    public function income(Organization $organization, DateTimeImmutable $from, DateTimeImmutable $through, ?array $spheres = null): int
    {
        $total = 0;
        foreach ($this->sumsByCategory($organization, $from, $through) as ['category' => $category, 'sphere' => $sphere, 'amount' => $amount]) {
            if ($category->isIncome() && ($spheres === null || in_array($sphere, $spheres, true))) {
                $total += $amount;
            }
        }

        return $total;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function issueViolations(Organization $organization, ReportKind $kind, DateTimeImmutable $from, DateTimeImmutable $through): array
    {
        $violations = [];
        if ($from > $through) {
            $violations[] = new TranslatableMessage('association_admin_reports.violation_range');
        }
        if (!$organization->isBooksClosedOn($through)) {
            $violations[] = new TranslatableMessage('association_admin_reports.violation_open_range');
        }
        if ($kind === ReportKind::Accounts || $kind === ReportKind::TimelyUse) {
            $year = $this->chart->fiscalYear($organization, $from);
            if ($year->start->format('Y-m-d') !== $from->format('Y-m-d') || $year->end->format('Y-m-d') !== $through->format('Y-m-d')) {
                $violations[] = new TranslatableMessage('association_admin_reports.violation_fiscal_year');
            } elseif ($this->chart->shortYear($organization, $year)) {
                $violations[] = new TranslatableMessage('association_admin_reports.violation_short_year');
            }
        }
        if ($kind === ReportKind::TimelyUse && !$this->timelyUse->applies($organization, $this->chart->fiscalYear($organization, $from))) {
            $violations[] = new TranslatableMessage('association_admin_reports.violation_below_threshold');
        }

        return $violations;
    }

    public function issue(Organization $organization, ReportKind $kind, DateTimeImmutable $from, DateTimeImmutable $through, ?User $actor): Report
    {
        $report = new Report($organization, $kind, $from, $through, (string) $actor?->getName(), $this->clock->now());
        $this->entityManager->persist($report);
        $this->freeze($report, $actor);
        $this->entityManager->flush();
        $this->log($report, $actor);

        return $report;
    }

    public function draftAudit(Organization $organization, DateTimeImmutable $from, DateTimeImmutable $through, ?User $actor): Report
    {
        $report = new Report($organization, ReportKind::Audit, $from, $through, (string) $actor?->getName(), $this->clock->now());
        $report->setAuditedOn($this->books->today());

        return $report;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function auditViolations(Report $report): array
    {
        $violations = [];
        if ($report->getRangeStart() > $report->getRangeEnd()) {
            $violations[] = new TranslatableMessage('association_admin_reports.violation_range');
        }
        if ($report->getAuditedOn() === null || $report->getRecommendsDischarge() === null) {
            $violations[] = new TranslatableMessage('association_admin_reports.violation_audit_incomplete');
        }

        return $violations;
    }

    public function saveAudit(Report $report, ?User $actor): void
    {
        $this->entityManager->persist($report);
        foreach ($this->confirmations->findForReport($report) as $confirmation) {
            $this->entityManager->remove($confirmation);
        }
        $this->entityManager->flush();
    }

    /**
     * @return list<Member>
     */
    public function auditors(Report $report): array
    {
        return $this->offices->auditorsOn($report->getOrganization(), $this->books->today());
    }

    /**
     * @return list<AuditConfirmation>
     */
    public function confirmationsOf(Report $report): array
    {
        return $this->confirmations->findForReport($report);
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function confirmViolations(Report $report, Member $member): array
    {
        if ($report->getKind() !== ReportKind::Audit || $report->isFrozen()) {
            return [new TranslatableMessage('association_admin_reports.violation_not_draft')];
        }
        if (!in_array($member, $this->auditors($report), true)) {
            return [new TranslatableMessage('association_admin_reports.violation_not_auditor')];
        }
        foreach ($this->confirmationsOf($report) as $confirmation) {
            if ($confirmation->getMember() === $member) {
                return [new TranslatableMessage('association_admin_reports.violation_confirmed')];
            }
        }

        return $this->auditViolations($report);
    }

    public function confirm(Report $report, Member $member, DateTimeImmutable $confirmedOn, bool $online, ?User $actor): void
    {
        $this->entityManager->persist(new AuditConfirmation($report, $member, $confirmedOn, $online, (string) $actor?->getName(), $this->clock->now()));
        $this->entityManager->flush();
        $this->activity->log(BooksChanged::TYPE, $actor, ['change' => BooksChanged::AUDIT_CONFIRMED, 'id' => (int) $report->getId()]);
        $confirmed = [];
        foreach ($this->confirmationsOf($report) as $confirmation) {
            $confirmed[] = $confirmation->getMember();
        }
        foreach ($this->auditors($report) as $auditor) {
            if (!in_array($auditor, $confirmed, true)) {
                return;
            }
        }
        $this->freeze($report, $actor);
        $this->entityManager->flush();
        $this->log($report, $actor);
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function attachViolations(Report $report, ?Assembly $assembly): array
    {
        $kinds = [ReportKind::Treasurer, ReportKind::Audit, ReportKind::Accounts];
        if (!$report->isFrozen() || !in_array($report->getKind(), $kinds, true)) {
            return [new TranslatableMessage('association_admin_reports.violation_not_attachable')];
        }
        if ($assembly !== null && $assembly->getOrganization() !== $report->getOrganization()) {
            return [new TranslatableMessage('association_admin_reports.violation_not_attachable')];
        }

        return [];
    }

    public function attach(Report $report, ?Assembly $assembly): void
    {
        $report->setAssembly($assembly);
        $this->entityManager->flush();
    }

    public function render(Report $report): string
    {
        $organization = $report->getOrganization();
        $from = $report->getRangeStart();
        $through = $report->getRangeEnd();
        $data = [
            'organization' => $organization,
            'report' => $report,
            'currency' => $organization->getCurrency(),
        ];
        if ($report->getKind() === ReportKind::Accounts) {
            $data['accounts'] = $this->accounts($organization, $from, $through);
        } elseif ($report->getKind() === ReportKind::Treasurer) {
            $data['treasurer'] = $this->treasurer($organization, $from, $through);
        } elseif ($report->getKind() === ReportKind::Audit) {
            $data['confirmations'] = $this->confirmationsOf($report);
        } else {
            $data['timelyUse'] = $this->timelyUse->account($organization, $this->chart->fiscalYear($organization, $from));
        }

        return $this->twig->render(self::TEMPLATES[$report->getKind()->value], $data);
    }

    public function refreeze(Report $report): void
    {
        $body = $this->render($report);
        $report->replaceBody($body, hash('sha256', $body));
    }

    private function freeze(Report $report, ?User $actor): void
    {
        $organization = $report->getOrganization();
        $bylaws = $this->bylaws->inForceOn($organization, $report->getRangeEnd());
        $bylawsVersion = $bylaws === null ? null : sprintf('%s (%s)', $bylaws->getLabel(), $bylaws->getAdoptedOn()->format('Y-m-d'));
        $body = $this->render($report);
        $report->freeze(
            $body,
            hash('sha256', $body),
            $bylawsVersion,
            $this->bylaws->rulebook($organization)->version(),
            (string) $actor?->getName(),
            $this->clock->now(),
        );
    }

    /**
     * @return list<array{category: Category, sphere: string, amount: int}>
     */
    private function sumsByCategory(Organization $organization, DateTimeImmutable $from, DateTimeImmutable $through, bool $bySphere = true): array
    {
        $sums = [];
        foreach ($this->bookings->findInRange($organization, $from, $through) as $booking) {
            $category = $booking->getCategory();
            if ($category === null) {
                continue;
            }
            $sphere = (string) $booking->getSphere();
            $key = $bySphere ? $sphere . '|' . $category->getId() : (string) $category->getId();
            $sums[$key] ??= ['category' => $category, 'sphere' => $sphere, 'amount' => 0];
            $sums[$key]['amount'] += $booking->getAmount();
        }
        uasort(
            $sums,
            static fn(array $a, array $b): int => (
                [$a['category']->getPosition(), $a['category']->getName()] <=> [$b['category']->getPosition(), $b['category']->getName()]
            ),
        );

        return array_values($sums);
    }

    private function log(Report $report, ?User $actor): void
    {
        $this->activity->log(BooksChanged::TYPE, $actor, ['change' => BooksChanged::REPORT_ISSUED, 'id' => (int) $report->getId()]);
    }
}
