<?php declare(strict_types=1);

namespace App\Enum;

enum EventType: int
{
    case All = 1;
    case Regular = 2;
    case Outdoor = 3;
    case Dinner = 4;
    case Online = 5;
}
