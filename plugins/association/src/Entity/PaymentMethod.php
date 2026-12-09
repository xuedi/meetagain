<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum PaymentMethod: string
{
    case Debit = 'debit';
    case Transfer = 'transfer';

    public function label(): string
    {
        return 'association_admin_charges.method_' . $this->value;
    }
}
