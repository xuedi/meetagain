<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum Presence: string
{
    case Absent = 'absent';
    case Room = 'room';
    case Online = 'online';

    public function label(): string
    {
        return 'association_resolution.presence_' . $this->value;
    }

    public function isPresent(): bool
    {
        return $this !== self::Absent;
    }
}
