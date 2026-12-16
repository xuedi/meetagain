<?php declare(strict_types=1);

namespace App\Enum;

enum EventAnnouncementState: string
{
    case Series = 'series';
    case Sent = 'sent';
    case Draft = 'draft';
    case Closed = 'closed';
    case Open = 'open';
}
