<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum MinutesState: string
{
    case Draft = 'draft';
    case Signing = 'signing';
    case Frozen = 'frozen';
    case Superseded = 'superseded';

    public function label(): string
    {
        return 'association_minutes.state_' . $this->value;
    }

    public function tagVariant(): string
    {
        return match ($this) {
            self::Draft => 'is-light',
            self::Signing => 'is-warning',
            self::Frozen => 'is-success',
            self::Superseded => 'is-dark',
        };
    }

    public function isLive(): bool
    {
        return $this === self::Draft || $this === self::Signing;
    }
}
