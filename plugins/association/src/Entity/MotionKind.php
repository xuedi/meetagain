<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum MotionKind: string
{
    case Ordinary = 'ordinary';
    case BylawsAmendment = 'bylaws_amendment';
    case PurposeChange = 'purpose_change';
    case Dissolution = 'dissolution';

    public function label(): string
    {
        return 'association_motion.kind_' . $this->value;
    }

    public function isFundamental(): bool
    {
        return $this !== self::Ordinary;
    }
}
