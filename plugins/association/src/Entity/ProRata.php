<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum ProRata: string
{
    case None = 'none';
    case StartedMonth = 'started_month';
    case FullMonth = 'full_month';

    public function label(): string
    {
        return 'association_admin_dues.pro_rata_' . $this->value;
    }
}
