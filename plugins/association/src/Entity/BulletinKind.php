<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum BulletinKind: string
{
    case General = 'general';
    case GeneralMeeting = 'general_meeting';

    public function label(): string
    {
        return 'association_admin_bulletins.kind_' . $this->value;
    }
}
