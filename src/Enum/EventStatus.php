<?php declare(strict_types=1);

namespace App\Enum;

enum EventStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Locked = 'locked';

    public const array VISIBLE = [self::Published, self::Locked];

    /** @return list<string> */
    public static function visibleValues(): array
    {
        return array_map(static fn(self $status): string => $status->value, self::VISIBLE);
    }

    /** @return array<string, self> */
    public static function getChoices(): array
    {
        return [
            'events.status_published' => self::Published,
            'events.status_locked' => self::Locked,
            'events.status_draft' => self::Draft,
        ];
    }
}
