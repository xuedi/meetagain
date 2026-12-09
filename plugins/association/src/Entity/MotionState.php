<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum MotionState: string
{
    case Received = 'received';
    case Admitted = 'admitted';
    case Refused = 'refused';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return 'association_motion.state_' . $this->value;
    }

    public function tagVariant(): string
    {
        return match ($this) {
            self::Received => 'is-warning',
            self::Admitted => 'is-success',
            self::Refused, self::Withdrawn => 'is-light',
        };
    }
}
