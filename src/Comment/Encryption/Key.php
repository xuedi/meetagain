<?php declare(strict_types=1);

namespace App\Comment\Encryption;

use SensitiveParameter;

final readonly class Key
{
    public function __construct(
        public string $id,
        #[SensitiveParameter]
        public string $bytes,
    ) {}
}
