<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum SignatureKind: string
{
    case Online = 'online';
    case Paper = 'paper';

    public function label(): string
    {
        return 'association_minutes.kind_' . $this->value;
    }
}
