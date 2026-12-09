<?php declare(strict_types=1);

namespace Plugin\Association\Books;

final readonly class AllowanceKind
{
    public function __construct(
        public string $key,
        public string $legalKey,
    ) {}
}
