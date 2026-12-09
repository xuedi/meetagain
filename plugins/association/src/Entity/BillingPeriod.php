<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum BillingPeriod: string
{
    case Yearly = 'yearly';
    case HalfYearly = 'half_yearly';
    case Quarterly = 'quarterly';
    case Monthly = 'monthly';

    public function months(): int
    {
        return match ($this) {
            self::Yearly => 12,
            self::HalfYearly => 6,
            self::Quarterly => 3,
            self::Monthly => 1,
        };
    }

    public function label(): string
    {
        return 'association_admin_dues.period_' . $this->value;
    }
}
