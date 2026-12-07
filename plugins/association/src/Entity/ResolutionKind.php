<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum ResolutionKind: string
{
    case Ordinary = 'ordinary';
    case Procedural = 'procedural';
    case Election = 'election';
    case BylawsAmendment = 'bylaws_amendment';
    case PurposeChange = 'purpose_change';
    case Dissolution = 'dissolution';

    public static function fromMotion(MotionKind $kind): self
    {
        return match ($kind) {
            MotionKind::Ordinary => self::Ordinary,
            MotionKind::BylawsAmendment => self::BylawsAmendment,
            MotionKind::PurposeChange => self::PurposeChange,
            MotionKind::Dissolution => self::Dissolution,
        };
    }

    public function label(): string
    {
        return 'association_resolution.kind_' . $this->value;
    }

    public function isFundamental(): bool
    {
        return $this === self::BylawsAmendment || $this === self::PurposeChange || $this === self::Dissolution;
    }
}
