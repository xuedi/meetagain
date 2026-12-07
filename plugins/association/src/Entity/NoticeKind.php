<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum NoticeKind: string
{
    case Dues = 'dues';
    case PreNotification = 'pre_notification';
    case Reminder = 'reminder';

    public function label(): string
    {
        return 'association_admin_charges.notice_' . $this->value;
    }
}
