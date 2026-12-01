<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

enum Representation: string
{
    case Majority = 'majority';
    case Individual = 'individual';
    case Joint = 'joint';

    public function label(): string
    {
        return 'association_admin_bylaws.representation_' . $this->value;
    }
}
