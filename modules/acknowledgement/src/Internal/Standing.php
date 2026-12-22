<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal;

enum Standing
{
    case Settled;
    case Open;
    case Refused;
}
