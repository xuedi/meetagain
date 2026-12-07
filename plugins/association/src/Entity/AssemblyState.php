<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum AssemblyState: string
{
    case Draft = 'draft';
    case Convened = 'convened';
    case Held = 'held';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return 'association_admin_assemblies.state_' . $this->value;
    }

    public function tagVariant(): string
    {
        return match ($this) {
            self::Draft => 'is-warning',
            self::Convened => 'is-success',
            self::Held, self::Cancelled => 'is-light',
        };
    }
}
