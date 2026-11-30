<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

use Symfony\Component\Translation\TranslatableMessage;

final readonly class Parameters
{
    private const array DAYS_IN_MONTH = [1 => 31, 2 => 28, 3 => 31, 4 => 30, 5 => 31, 6 => 30, 7 => 31, 8 => 31, 9 => 30, 10 => 31, 11 => 30, 12 => 31];

    public function __construct(
        public int $noticeMonths,
        public bool $endOfBusinessYearOnly,
        public int $businessYearStartMonth,
        public int $businessYearStartDay,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, self $defaults): self
    {
        return new self(
            noticeMonths: (int) ($data['notice_months'] ?? $defaults->noticeMonths),
            endOfBusinessYearOnly: (bool) ($data['end_of_business_year_only'] ?? $defaults->endOfBusinessYearOnly),
            businessYearStartMonth: (int) ($data['business_year_start_month'] ?? $defaults->businessYearStartMonth),
            businessYearStartDay: (int) ($data['business_year_start_day'] ?? $defaults->businessYearStartDay),
        );
    }

    /**
     * @return array{notice_months: int, end_of_business_year_only: bool, business_year_start_month: int, business_year_start_day: int}
     */
    public function toArray(): array
    {
        return [
            'notice_months' => $this->noticeMonths,
            'end_of_business_year_only' => $this->endOfBusinessYearOnly,
            'business_year_start_month' => $this->businessYearStartMonth,
            'business_year_start_day' => $this->businessYearStartDay,
        ];
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function violations(): array
    {
        $violations = [];
        if ($this->noticeMonths < 0) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_notice_negative');
        }
        $daysInMonth = self::DAYS_IN_MONTH[$this->businessYearStartMonth] ?? null;
        if ($daysInMonth === null || $this->businessYearStartDay < 1 || $this->businessYearStartDay > $daysInMonth) {
            $violations[] = new TranslatableMessage('association_admin_bylaws.violation_business_year_start');
        }

        return $violations;
    }
}
