<?php declare(strict_types=1);

namespace App\Comment;

final readonly class SendWording
{
    public function __construct(
        public string $button,
        public string $confirm,
        public string $sentNote,
    ) {}
}
