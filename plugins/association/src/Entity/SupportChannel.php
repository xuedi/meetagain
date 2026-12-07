<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum SupportChannel: string
{
    case Online = 'online';
    case Paper = 'paper';

    public function label(): string
    {
        return 'association_demand.channel_' . $this->value;
    }
}
