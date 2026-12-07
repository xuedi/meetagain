<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum DemandState: string
{
    case Collecting = 'collecting';
    case Met = 'met';
    case Convened = 'convened';
    case Refused = 'refused';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return 'association_demand.state_' . $this->value;
    }

    public function tagVariant(): string
    {
        return match ($this) {
            self::Met => 'is-warning',
            self::Convened => 'is-success',
            self::Collecting, self::Refused, self::Withdrawn => 'is-light',
        };
    }

    public function isOpen(): bool
    {
        return $this === self::Collecting || $this === self::Met;
    }
}
