<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum AssemblyForm: string
{
    case InPerson = 'in_person';
    case Hybrid = 'hybrid';
    case Virtual = 'virtual';

    public function label(): string
    {
        return 'association_admin_assemblies.form_' . $this->value;
    }

    public function isOnline(): bool
    {
        return $this !== self::InPerson;
    }
}
