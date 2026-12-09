<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum CollectionState: string
{
    case Draft = 'draft';
    case Notified = 'notified';
    case Exported = 'exported';

    public function label(): string
    {
        return 'association_admin_collections.state_' . $this->value;
    }

    public function tagVariant(): string
    {
        return match ($this) {
            self::Draft => 'is-light',
            self::Notified => 'is-warning',
            self::Exported => 'is-success',
        };
    }
}
