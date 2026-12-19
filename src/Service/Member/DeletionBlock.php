<?php declare(strict_types=1);

namespace App\Service\Member;

final readonly class DeletionBlock
{
    public function __construct(
        public string $reason,
        public ?string $resolveRoute = null,
        public ?string $resolveLabel = null,
    ) {}
}
