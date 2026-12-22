<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal;

enum State: string
{
    case Unapproved = 'unapproved';
    case Approved = 'approved';
    case Changed = 'changed';
    case Removed = 'removed';

    public function label(): string
    {
        return match ($this) {
            self::Unapproved => 'admin_page_version.state_unapproved',
            self::Approved => 'admin_page_version.state_approved',
            self::Changed => 'admin_page_version.state_changed',
            self::Removed => 'admin_page_version.state_removed',
        };
    }

    public function tagVariant(): string
    {
        return match ($this) {
            self::Approved => 'is-success',
            self::Unapproved => 'is-warning',
            self::Changed => 'is-danger',
            self::Removed => 'is-light',
        };
    }

    public function isApprovable(): bool
    {
        return $this === self::Unapproved || $this === self::Changed;
    }
}
