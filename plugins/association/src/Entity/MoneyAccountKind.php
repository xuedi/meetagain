<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum MoneyAccountKind: string
{
    case Bank = 'bank';
    case Cash = 'cash';

    public function label(): string
    {
        return 'association_admin_books.account_kind_' . $this->value;
    }
}
