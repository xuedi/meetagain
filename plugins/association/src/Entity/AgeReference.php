<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum AgeReference: string
{
    case PeriodStart = 'period_start';
    case JanuaryFirst = 'january_first';

    public function label(): string
    {
        return 'association_admin_dues.age_reference_' . $this->value;
    }
}
