<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

enum SequenceType: string
{
    case First = 'FRST';
    case Recurring = 'RCUR';
}
