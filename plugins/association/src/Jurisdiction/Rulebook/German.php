<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction\Rulebook;

use DateTimeImmutable;
use Override;
use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\ExemptionKind;
use Plugin\Association\Entity\ExemptionNotice;
use Plugin\Association\Entity\ReceiptKind;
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

    public const string VERSION = '2026-12.4';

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
    public function version(): string
    {
        return self::VERSION;
    }
}
