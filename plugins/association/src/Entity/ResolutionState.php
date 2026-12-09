<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum ResolutionState: string
{
    case Prepared = 'prepared';
    case Voting = 'voting';
    case Awaiting = 'awaiting';
    case Closed = 'closed';

    public function label(): string
    {
        return 'association_resolution.state_' . $this->value;
    }

    public function tagVariant(): string
    {
        return match ($this) {
            self::Voting => 'is-success',
            self::Awaiting => 'is-warning',
            self::Prepared, self::Closed => 'is-light',
        };
    }
}
