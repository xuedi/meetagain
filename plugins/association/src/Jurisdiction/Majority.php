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

    public function stricter(self $other): self
    {
        $cases = self::cases();

        return array_search($other, $cases, true) > array_search($this, $cases, true) ? $other : $this;
    }
}
