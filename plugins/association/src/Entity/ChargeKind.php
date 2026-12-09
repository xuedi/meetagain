<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum ChargeKind: string
{
    case Dues = 'dues';
    case Admission = 'admission';
    case ReturnFee = 'return_fee';
    case DunningFee = 'dunning_fee';
    case Manual = 'manual';
    case Credit = 'credit';

    public function label(): string
    {
        return 'association_admin_charges.kind_' . $this->value;
    }
}
