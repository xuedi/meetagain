<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum DonationOrigin: string
{
    case Private = 'private';
    case Business = 'business';
    case Unknown = 'unknown';

    public function label(): string
    {
        return 'association_admin_donations.origin_' . $this->value;
    }
}
