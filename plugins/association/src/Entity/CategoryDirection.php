<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum CategoryDirection: string
{
    case Income = 'income';
    case Expense = 'expense';

    public function label(): string
    {
        return 'association_admin_books.direction_' . $this->value;
    }
}
