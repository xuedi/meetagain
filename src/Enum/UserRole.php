<?php declare(strict_types=1);

namespace App\Enum;

enum UserRole: string
{
    case Admin = 'ADMIN';
    case User = 'USER';
    case System = 'SYSTEM';

    public const ROLE_ADMIN = 'ROLE_ADMIN';
    public const ROLE_USER = 'ROLE_USER';
    public const ROLE_SYSTEM = 'ROLE_SYSTEM';

    /** @return array<string, self> */
    public static function getChoices(): array
    {
        return [
            'admin_member.role_admin' => self::Admin,
            'admin_member.role_user' => self::User,
        ];
    }

    public function toRoleString(): string
    {
        return 'ROLE_' . $this->value;
    }

    public static function fromRoleString(string $role): self
    {
        return match ($role) {
            'ROLE_ADMIN' => self::Admin,
            'ROLE_SYSTEM' => self::System,
            default => self::User,
        };
    }
}
