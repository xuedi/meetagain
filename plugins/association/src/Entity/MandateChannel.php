<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum MandateChannel: string
{
    case Paper = 'paper';
    case Online = 'online';

    public function label(): string
    {
        return 'association_admin_mandates.channel_' . $this->value;
    }
}
