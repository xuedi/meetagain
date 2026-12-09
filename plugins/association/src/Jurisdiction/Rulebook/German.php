<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction\Rulebook;

use DateTimeImmutable;
use Override;
use Plugin\Association\Books\AllowanceKind;
use Plugin\Association\Books\CategoryDefault;
use Plugin\Association\Books\Counter;
use Plugin\Association\Books\RetentionClass;
use Plugin\Association\Books\TimelyUseRules;
use Plugin\Association\Entity\Category;
use Plugin\Association\Entity\CategoryDirection;
use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\ExemptionKind;
use Plugin\Association\Entity\ExemptionNotice;
use Plugin\Association\Entity\ReceiptKind;
use Plugin\Association\Jurisdiction\LegalValue;
use Plugin\Association\Jurisdiction\Majority;
use Plugin\Association\Jurisdiction\NoticeCalendar;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Jurisdiction\Representation;
use Plugin\Association\Jurisdiction\RulebookInterface;
use Plugin\Association\Jurisdiction\Tally;
use Plugin\Association\Jurisdiction\VoteArithmetic;
use Symfony\Component\Translation\TranslatableMessage;

final readonly class German implements RulebookInterface
{
    public const string JURISDICTION = 'de';

    public const int MAXIMUM_NOTICE_MONTHS = 24;

    public const int FORMER_MEMBER_RETENTION_YEARS = 3;

    public const int EMAIL_RECEIPT_DAYS = 1;

    public const int LETTER_RECEIPT_DAYS = 3;

    public const int NOTICE_RECEIPT_YEARS = 5;

    public const int DETERMINATION_RECEIPT_YEARS = 3;

    public const string RECEIPT_TEMPLATE_VERSION = 'BMF 2013-11-07';

    private const array RECEIPT_TEMPLATES = [
        'money' => '@Association/receipts/de/money.html.twig',
        'money_collective' => '@Association/receipts/de/money_collective.html.twig',
        'in_kind' => '@Association/receipts/de/in_kind.html.twig',
    ];

    public const string VERSION = '2026-12.5';

    public const string SPHERE_IDEALISTIC = 'idealistic';
    public const string SPHERE_ASSETS = 'assets';
    public const string SPHERE_PURPOSE = 'purpose';
    public const string SPHERE_COMMERCIAL = 'commercial';

    public const string TRAINER_ALLOWANCE = 'trainer_allowance';
    public const string VOLUNTEER_ALLOWANCE = 'volunteer_allowance';
    public const string LIABILITY_CAP = 'liability_cap';
    public const string COMMERCIAL_REVENUE_LIMIT = 'commercial_revenue_limit';
    public const string SMALL_BUSINESS_PRIOR_YEAR = 'small_business_prior_year';
    public const string SMALL_BUSINESS_CURRENT_YEAR = 'small_business_current_year';
    public const string TIMELY_USE_THRESHOLD = 'timely_use_threshold';
    public const string RETENTION_BOOKS = 'retention_books';
    public const string RETENTION_VOUCHERS = 'retention_vouchers';
    public const string RETENTION_LETTERS = 'retention_letters';

    public const int TIMELY_USE_YEARS = 2;

    public function __construct(
        private NoticeCalendar $calendar,
        private VoteArithmetic $arithmetic,
    ) {}

    #[Override]
    public function getJurisdiction(): string
    {
        return self::JURISDICTION;
    }

    #[Override]
    public function getLabel(): string
    {
        return 'association_admin_organization.jurisdiction_de';
    }

    #[Override]
    public function defaults(): Parameters
    {
        return new Parameters(
            noticeMonths: 0,
            endOfBusinessYearOnly: false,
            businessYearStartMonth: 1,
            businessYearStartDay: 1,
            representation: Representation::Majority,
            jointSignatories: 2,
            termHoldover: false,
        );
    }

    #[Override]
    public function violations(Parameters $parameters): array
    {
        $violations = [];
        if ($parameters->noticeMonths > self::MAXIMUM_NOTICE_MONTHS) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_notice_cap_de', ['%months%' => self::MAXIMUM_NOTICE_MONTHS]);
        }
        if (($parameters->minority->numerator * 2) > $parameters->minority->denominator) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_minority_cap_de');
        }

        return $violations;
    }

    #[Override]
    public function exitDate(DateTimeImmutable $noticeReceivedOn, Parameters $parameters): DateTimeImmutable
    {
        return $this->calendar->exitDate($noticeReceivedOn, $parameters);
    }

    #[Override]
    public function formerRetentionYears(): ?int
    {
        return self::FORMER_MEMBER_RETENTION_YEARS;
    }

    #[Override]
    public function lastDispatchDay(DateTimeImmutable $meetingOn, int $noticeDays, DeliveryChannel $channel): DateTimeImmutable
    {
        $receiptDays = match ($channel) {
            DeliveryChannel::Email => self::EMAIL_RECEIPT_DAYS,
            DeliveryChannel::Letter => self::LETTER_RECEIPT_DAYS,
            DeliveryChannel::Handover => 0,
        };

        return $meetingOn->setTime(0, 0)->modify(sprintf('-%d days', $noticeDays + 1 + $receiptDays));
    }

    #[Override]
    public function lastMotionDay(DateTimeImmutable $meetingOn, int $days): DateTimeImmutable
    {
        return $meetingOn->setTime(0, 0)->modify(sprintf('-%d days', $days + 1));
    }

    #[Override]
    public function carried(Majority $majority, Tally $tally): bool
    {
        return $this->arithmetic->carried($majority, $tally);
    }

    #[Override]
    public function quorate(Tally $tally, ?int $quorumPercent): bool
    {
        return $this->arithmetic->quorate($tally, $quorumPercent);
    }

    #[Override]
    public function elected(array $candidateVotes, int $no, int $abstain, int $round, Majority $majority): ?int
    {
        return $this->arithmetic->elected($candidateVotes, $no, $abstain, $round, $majority);
    }

    #[Override]
    public function minorityThreshold(int $members, Parameters $parameters): int
    {
        return $this->arithmetic->minorityThreshold($members, $parameters->minority->numerator, $parameters->minority->denominator);
    }

    #[Override]
    public function issuesReceipts(): bool
    {
        return true;
    }

    #[Override]
    public function receiptTemplate(ReceiptKind $kind): ?string
    {
        return self::RECEIPT_TEMPLATES[$kind->value];
    }

    #[Override]
    public function receiptTemplateVersion(): ?string
    {
        return self::RECEIPT_TEMPLATE_VERSION;
    }

    #[Override]
    public function lastReceiptDay(ExemptionNotice $notice): ?DateTimeImmutable
    {
        $years = $notice->getKind() === ExemptionKind::Determination ? self::DETERMINATION_RECEIPT_YEARS : self::NOTICE_RECEIPT_YEARS;

        return $this->calendar->addMonths($notice->getIssuedOn()->setTime(0, 0), $years * 12);
    }

    #[Override]
    public function legalValues(): array
    {
        return [
            LegalValue::money(self::TRAINER_ALLOWANCE, '2007-01-01', 210_000),
            LegalValue::money(self::TRAINER_ALLOWANCE, '2013-01-01', 240_000),
            LegalValue::money(self::TRAINER_ALLOWANCE, '2021-01-01', 300_000),
            LegalValue::money(self::TRAINER_ALLOWANCE, '2026-01-01', 330_000),
            LegalValue::money(self::VOLUNTEER_ALLOWANCE, '2007-01-01', 50_000),
            LegalValue::money(self::VOLUNTEER_ALLOWANCE, '2013-01-01', 72_000),
            LegalValue::money(self::VOLUNTEER_ALLOWANCE, '2021-01-01', 84_000),
            LegalValue::money(self::VOLUNTEER_ALLOWANCE, '2026-01-01', 96_000),
            LegalValue::money(self::LIABILITY_CAP, '2009-10-03', 50_000),
            LegalValue::money(self::LIABILITY_CAP, '2013-03-29', 72_000),
            LegalValue::money(self::LIABILITY_CAP, '2021-04-07', 84_000),
            LegalValue::money(self::LIABILITY_CAP, '2026-01-01', 330_000),
            LegalValue::money(self::COMMERCIAL_REVENUE_LIMIT, '2007-01-01', 3_500_000),
            LegalValue::money(self::COMMERCIAL_REVENUE_LIMIT, '2020-01-01', 4_500_000),
            LegalValue::money(self::COMMERCIAL_REVENUE_LIMIT, '2026-01-01', 5_000_000),
            LegalValue::money(self::SMALL_BUSINESS_PRIOR_YEAR, '2003-01-01', 1_750_000),
            LegalValue::money(self::SMALL_BUSINESS_PRIOR_YEAR, '2020-01-01', 2_200_000),
            LegalValue::money(self::SMALL_BUSINESS_PRIOR_YEAR, '2025-01-01', 2_500_000),
            LegalValue::money(self::SMALL_BUSINESS_CURRENT_YEAR, '2003-01-01', 5_000_000),
            LegalValue::money(self::SMALL_BUSINESS_CURRENT_YEAR, '2025-01-01', 10_000_000),
            LegalValue::money(self::TIMELY_USE_THRESHOLD, '2020-12-29', 4_500_000),
            LegalValue::money(self::TIMELY_USE_THRESHOLD, '2026-01-01', 10_000_000),
            LegalValue::years(self::RETENTION_BOOKS, '1977-01-01', 10),
            LegalValue::years(self::RETENTION_VOUCHERS, '1977-01-01', 10),
            LegalValue::years(self::RETENTION_VOUCHERS, '2025-01-01', 8),
            LegalValue::years(self::RETENTION_LETTERS, '1977-01-01', 6),
        ];
    }

    #[Override]
    public function spheres(): array
    {
        return [self::SPHERE_IDEALISTIC, self::SPHERE_ASSETS, self::SPHERE_PURPOSE, self::SPHERE_COMMERCIAL];
    }

    #[Override]
    public function defaultCategories(): array
    {
        $income = CategoryDirection::Income;
        $expense = CategoryDirection::Expense;

        return [
            new CategoryDefault('association_admin_books.category_dues', $income, self::SPHERE_IDEALISTIC, Category::ROLE_DUES),
            new CategoryDefault('association_admin_books.category_fees', $income, self::SPHERE_IDEALISTIC, Category::ROLE_FEES),
            new CategoryDefault('association_admin_books.category_donations', $income, self::SPHERE_IDEALISTIC, Category::ROLE_DONATIONS),
            new CategoryDefault('association_admin_books.category_grants', $income, self::SPHERE_IDEALISTIC),
            new CategoryDefault('association_admin_books.category_interest', $income, self::SPHERE_ASSETS),
            new CategoryDefault('association_admin_books.category_rent_income', $income, self::SPHERE_ASSETS),
            new CategoryDefault('association_admin_books.category_course_fees', $income, self::SPHERE_PURPOSE),
            new CategoryDefault('association_admin_books.category_tickets', $income, self::SPHERE_PURPOSE),
            new CategoryDefault('association_admin_books.category_sales', $income, self::SPHERE_COMMERCIAL),
            new CategoryDefault('association_admin_books.category_sponsoring', $income, self::SPHERE_COMMERCIAL),
            new CategoryDefault('association_admin_books.category_trainer_allowances', $expense, self::SPHERE_IDEALISTIC, Category::ALLOWANCE_ROLE . 'trainer'),
            new CategoryDefault(
                'association_admin_books.category_volunteer_allowances',
                $expense,
                self::SPHERE_IDEALISTIC,
                Category::ALLOWANCE_ROLE . 'volunteer',
            ),
            new CategoryDefault('association_admin_books.category_rent', $expense, self::SPHERE_IDEALISTIC),
            new CategoryDefault('association_admin_books.category_equipment', $expense, self::SPHERE_IDEALISTIC),
            new CategoryDefault('association_admin_books.category_insurance', $expense, self::SPHERE_IDEALISTIC),
            new CategoryDefault('association_admin_books.category_federation_fees', $expense, self::SPHERE_IDEALISTIC),
            new CategoryDefault('association_admin_books.category_office', $expense, self::SPHERE_IDEALISTIC),
            new CategoryDefault('association_admin_books.category_travel', $expense, self::SPHERE_IDEALISTIC),
            new CategoryDefault('association_admin_books.category_bank_fees', $expense, self::SPHERE_IDEALISTIC, Category::ROLE_BANK_FEES),
            new CategoryDefault('association_admin_books.category_event_costs', $expense, self::SPHERE_PURPOSE),
            new CategoryDefault('association_admin_books.category_purchases', $expense, self::SPHERE_COMMERCIAL),
            new CategoryDefault('association_admin_books.category_cash_difference', $expense, self::SPHERE_COMMERCIAL, Category::ROLE_CASH_DIFFERENCE),
        ];
    }

    #[Override]
    public function counters(): array
    {
        $turnover = [self::SPHERE_ASSETS, self::SPHERE_PURPOSE, self::SPHERE_COMMERCIAL];

        return [
            new Counter('commercial_revenue', self::COMMERCIAL_REVENUE_LIMIT, [self::SPHERE_COMMERCIAL], false),
            new Counter('small_business_prior_year', self::SMALL_BUSINESS_PRIOR_YEAR, $turnover, true),
            new Counter('small_business_current_year', self::SMALL_BUSINESS_CURRENT_YEAR, $turnover, false),
        ];
    }

    #[Override]
    public function allowanceKinds(): array
    {
        return [
            new AllowanceKind('trainer', self::TRAINER_ALLOWANCE),
            new AllowanceKind('volunteer', self::VOLUNTEER_ALLOWANCE),
        ];
    }

    #[Override]
    public function liabilityCapKey(): ?string
    {
        return self::LIABILITY_CAP;
    }

    #[Override]
    public function timelyUse(): ?TimelyUseRules
    {
        return new TimelyUseRules(
            thresholdKey: self::TIMELY_USE_THRESHOLD,
            spendingYears: self::TIMELY_USE_YEARS,
            reserveKinds: ['project', 'replacement', 'free', 'holding'],
            freeReserveKind: 'free',
            freeReserveAssetDivisor: 3,
            freeReserveOtherPercent: 10,
        );
    }

    #[Override]
    public function retentionPeriods(): array
    {
        return [
            RetentionClass::BOOKS => self::RETENTION_BOOKS,
            RetentionClass::VOUCHERS => self::RETENTION_VOUCHERS,
            RetentionClass::LETTERS => self::RETENTION_LETTERS,
        ];
    }

    #[Override]
    public function retentionEndsOn(DateTimeImmutable $documentDate, int $years): DateTimeImmutable
    {
        return new DateTimeImmutable(sprintf('%d-12-31', (int) $documentDate->format('Y') + $years));
    }

    #[Override]
    public function version(): string
    {
        return self::VERSION;
    }
}
