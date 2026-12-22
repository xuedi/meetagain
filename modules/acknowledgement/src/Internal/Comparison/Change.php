<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Comparison;

enum Change: string
{
    case Unchanged = 'unchanged';
    case Changed = 'changed';
    case Added = 'added';
    case Removed = 'removed';

    public function label(): string
    {
        return match ($this) {
            self::Unchanged => 'review_page_version.change_unchanged',
            self::Changed => 'review_page_version.change_changed',
            self::Added => 'review_page_version.change_added',
            self::Removed => 'review_page_version.change_removed',
        };
    }

    public function tagVariant(): string
    {
        return match ($this) {
            self::Unchanged => 'is-light',
            self::Changed => 'is-warning',
            self::Added => 'is-success',
            self::Removed => 'is-danger',
        };
    }
}
