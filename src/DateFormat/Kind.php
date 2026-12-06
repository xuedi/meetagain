<?php declare(strict_types=1);

namespace App\DateFormat;

enum Kind: string
{
    case Date = 'date';
    case DateTime = 'datetime';
    case Time = 'time';
}
