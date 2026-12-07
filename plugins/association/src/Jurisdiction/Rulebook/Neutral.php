<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction\Rulebook;

use DateTimeImmutable;
use Override;
use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\ExemptionNotice;
use Plugin\Association\Entity\ReceiptKind;
use Plugin\Association\Jurisdiction\Majority;
use Plugin\Association\Jurisdiction\NoticeCalendar;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Jurisdiction\Representation;
use Plugin\Association\Jurisdiction\RulebookInterface;
use Plugin\Association\Jurisdiction\Tally;
use Plugin\Association\Jurisdiction\VoteArithmetic;

final readonly class Neutral implements RulebookInterface
{
    public const string JURISDICTION = '';

    public const string VERSION = '4';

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
        return 'association_admin_organization.jurisdiction_neutral';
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
        return [];
    }

    #[Override]
    public function exitDate(DateTimeImmutable $noticeReceivedOn, Parameters $parameters): DateTimeImmutable
    {
        return $this->calendar->exitDate($noticeReceivedOn, $parameters);
    }

    #[Override]
    public function formerRetentionYears(): ?int
    {
        return null;
    }

    #[Override]
    public function lastDispatchDay(DateTimeImmutable $meetingOn, int $noticeDays, DeliveryChannel $channel): DateTimeImmutable
    {
        return $meetingOn->setTime(0, 0)->modify(sprintf('-%d days', $noticeDays));
    }

    #[Override]
    public function lastMotionDay(DateTimeImmutable $meetingOn, int $days): DateTimeImmutable
    {
        return $meetingOn->setTime(0, 0)->modify(sprintf('-%d days', $days));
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
        return false;
    }

    #[Override]
    public function receiptTemplate(ReceiptKind $kind): ?string
    {
        return null;
    }

    #[Override]
    public function receiptTemplateVersion(): ?string
    {
        return null;
    }

    #[Override]
    public function lastReceiptDay(ExemptionNotice $notice): ?DateTimeImmutable
    {
        return null;
    }

    #[Override]
    public function version(): string
    {
        return self::VERSION;
    }
}
