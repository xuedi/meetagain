<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum DeliveryChannel: string
{
    case Email = 'email';
    case Letter = 'letter';
    case Handover = 'handover';

    public function label(): string
    {
        return 'association_admin_assemblies.channel_' . $this->value;
    }
}
