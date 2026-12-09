<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum EntryAssignment: string
{
    case Allocated = 'allocated';
    case Donation = 'donation';
    case OtherIncome = 'other_income';
    case Returned = 'returned';

    public function label(): string
    {
        return 'association_admin_bank.assignment_' . $this->value;
    }
}
