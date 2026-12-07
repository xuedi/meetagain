<?php declare(strict_types=1);

namespace Plugin\Association\Jurisdiction;

enum Majority: string
{
    case Simple = 'simple';
    case TwoThirds = 'two_thirds';
    case ThreeQuarters = 'three_quarters';
    case AllMembers = 'all_members';

    public function label(): string
    {
        return 'association_resolution.majority_' . $this->value;
    }
}
