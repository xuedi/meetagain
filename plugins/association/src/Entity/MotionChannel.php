<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum MotionChannel: string
{
    case Online = 'online';
    case Letter = 'letter';
    case Email = 'email';
    case Meeting = 'meeting';

    public function label(): string
    {
        return 'association_motion.channel_' . $this->value;
    }
}
