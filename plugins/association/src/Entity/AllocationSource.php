<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum AllocationSource: string
{
    case Bank = 'bank';
    case Debit = 'debit';
    case Hand = 'hand';

    public function label(): string
    {
        return 'association_admin_charges.source_' . $this->value;
    }
}
