<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum ExemptionKind: string
{
    case Notice = 'notice';
    case Annex = 'annex';
    case Determination = 'determination';

    public function label(): string
    {
        return 'association_admin_finances.exemption_kind_' . $this->value;
    }
}
