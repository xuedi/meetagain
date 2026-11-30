<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum OfficeAccess: string
{
    case Manage = 'manage';
    case Read = 'read';
    case None = 'none';

    public function label(): string
    {
        return 'association_admin_offices.access_' . $this->value;
    }
}
