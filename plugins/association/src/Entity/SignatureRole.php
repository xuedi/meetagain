<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum SignatureRole: string
{
    case Chair = 'chair';
    case MinuteTaker = 'minute_taker';
    case Board = 'board';

    public function label(): string
    {
        return 'association_minutes.role_' . $this->value;
    }
}
