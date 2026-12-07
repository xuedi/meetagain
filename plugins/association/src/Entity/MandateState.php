<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum MandateState: string
{
    case Usable = 'usable';
    case Lapsed = 'lapsed';
    case Revoked = 'revoked';
    case Unusable = 'unusable';

    public function label(): string
    {
        return 'association_admin_mandates.state_' . $this->value;
    }

    public function tagVariant(): string
    {
        return match ($this) {
            self::Usable => 'is-success',
            self::Lapsed => 'is-warning',
            self::Revoked => 'is-light',
            self::Unusable => 'is-danger',
        };
    }
}
