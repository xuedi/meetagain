<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum ChargeState: string
{
    case Open = 'open';
    case PartlyPaid = 'partly_paid';
    case Overdue = 'overdue';
    case Paid = 'paid';
    case Settled = 'settled';
    case Credit = 'credit';

    public function isOutstanding(): bool
    {
        return $this === self::Open || $this === self::PartlyPaid || $this === self::Overdue;
    }

    public function label(): string
    {
        return 'association_admin_charges.state_' . $this->value;
    }

    public function tagVariant(): string
    {
        return match ($this) {
            self::Paid, self::Settled => 'is-success',
            self::Overdue => 'is-danger',
            self::Open, self::PartlyPaid => 'is-warning',
            self::Credit => 'is-light',
        };
    }
}
