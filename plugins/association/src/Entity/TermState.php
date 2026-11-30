<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum TermState: string
{
    case Upcoming = 'upcoming';
    case Current = 'current';
    case HeldOver = 'held_over';
    case Ended = 'ended';

    public function label(): string
    {
        return 'association_admin_offices.state_' . $this->value;
    }

    public function tagVariant(): string
    {
        return match ($this) {
            self::Current => 'is-success',
            self::HeldOver, self::Upcoming => 'is-warning',
            self::Ended => 'is-light',
        };
    }

    public function isInOffice(): bool
    {
        return $this === self::Current || $this === self::HeldOver;
    }
}
