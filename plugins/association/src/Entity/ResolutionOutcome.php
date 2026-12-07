<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum ResolutionOutcome: string
{
    case Carried = 'carried';
    case Rejected = 'rejected';

    public function label(): string
    {
        return 'association_resolution.outcome_' . $this->value;
    }

    public function tagVariant(): string
    {
        return $this === self::Carried ? 'is-success' : 'is-light';
    }
}
