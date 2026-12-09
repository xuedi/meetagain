<?php declare(strict_types=1);

namespace Plugin\Association\Books;

use Plugin\Association\Entity\CategoryDirection;

final readonly class CategoryDefault
{
    public function __construct(
        public string $nameKey,
        public CategoryDirection $direction,
        public string $sphere,
        public ?string $role = null,
        public ?string $account = null,
    ) {}
}
