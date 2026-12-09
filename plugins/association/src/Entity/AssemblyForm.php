<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum AssemblyForm: string
{
    case InPerson = 'in_person';
    case Hybrid = 'hybrid';
    case Virtual = 'virtual';
    case Circular = 'circular';

    public function label(): string
    {
        return 'association_admin_assemblies.form_' . $this->value;
    }

    public function isOnline(): bool
    {
        return $this === self::Hybrid || $this === self::Virtual;
    }

    public function isCircular(): bool
    {
        return $this === self::Circular;
    }
}
