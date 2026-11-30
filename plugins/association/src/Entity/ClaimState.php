<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum ClaimState: string
{
    case Open = 'open';
    case Declined = 'declined';

    public function label(): string
    {
        return 'association_admin_claims.state_' . $this->value;
    }

    public function tagVariant(): string
    {
        return match ($this) {
            self::Open => 'is-warning',
            self::Declined => 'is-light',
        };
    }
}
