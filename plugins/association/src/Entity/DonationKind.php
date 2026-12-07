<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum DonationKind: string
{
    case Money = 'money';
    case InKind = 'in_kind';
    case Waiver = 'waiver';

    public function isMoney(): bool
    {
        return $this !== self::InKind;
    }

    public function label(): string
    {
        return 'association_admin_donations.kind_' . $this->value;
    }
}
