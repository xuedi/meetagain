<?php declare(strict_types=1);

namespace Module\Acknowledgement\Contract;

enum Outcome: string
{
    case Acknowledged = 'acknowledged';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Acknowledged => 'review_page_version.outcome_acknowledged',
            self::Declined => 'review_page_version.outcome_declined',
        };
    }

    public function tagVariant(): string
    {
        return match ($this) {
            self::Acknowledged => 'is-success',
            self::Declined => 'is-danger',
        };
    }
}
