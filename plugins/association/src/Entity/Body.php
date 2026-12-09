<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum Body: string
{
    case Members = 'members';
    case Board = 'board';

    public function label(): string
    {
        return 'association_admin_assemblies.body_' . $this->value;
    }

    public function registerPrefix(): string
    {
        return $this === self::Board ? 'V ' : '';
    }
}
