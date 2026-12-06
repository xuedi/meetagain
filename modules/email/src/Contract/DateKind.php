<?php declare(strict_types=1);

namespace Module\Email\Contract;

enum DateKind: string
{
    case Date = 'date';
    case DateTime = 'datetime';
    case Time = 'time';
}
