<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction\Rulebook;

use DateTimeImmutable;
use Override;
use Plugin\Association\Jurisdiction\NoticeCalendar;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Jurisdiction\Representation;
use Plugin\Association\Jurisdiction\RulebookInterface;
use Symfony\Component\Translation\TranslatableMessage;

final readonly class German implements RulebookInterface
{
    public const string JURISDICTION = 'de';

    public const int MAXIMUM_NOTICE_MONTHS = 24;

    public const int FORMER_MEMBER_RETENTION_YEARS = 3;

    public function __construct(
        private NoticeCalendar $calendar,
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
        if ($parameters->noticeMonths > self::MAXIMUM_NOTICE_MONTHS) {
            return [new TranslatableMessage('association_admin_bylaws.violation_notice_cap_de', ['%months%' => self::MAXIMUM_NOTICE_MONTHS])];
        }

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
        return self::FORMER_MEMBER_RETENTION_YEARS;
    }
}
