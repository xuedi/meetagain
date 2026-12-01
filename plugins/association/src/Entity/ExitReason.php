<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum ExitReason: string
{
    case Notice = 'notice';
    case Expelled = 'expelled';
    case Deceased = 'deceased';
    case Other = 'other';

    public function label(): string
    {
        return 'association_admin_register.exit_reason_' . $this->value;
    }

    /**
     * @return list<self>
     */
    public static function recordable(): array
    {
        return [self::Expelled, self::Deceased, self::Other];
    }
}
