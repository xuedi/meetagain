<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum TermEndReason: string
{
    case Resigned = 'resigned';
    case Revoked = 'revoked';
    case Expired = 'expired';
    case Succeeded = 'succeeded';
    case Other = 'other';

    public function label(): string
    {
        return 'association_admin_offices.end_reason_' . $this->value;
    }

    /**
     * @return list<self>
     */
    public static function recordable(): array
    {
        return [self::Resigned, self::Revoked, self::Expired, self::Other];
    }
}
