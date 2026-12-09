<?php declare(strict_types=1);

namespace Plugin\Association\Books;

final readonly class Counter
{
    /**
     * @param list<string> $spheres
     */
    public function __construct(
        public string $key,
        public string $legalKey,
        public array $spheres,
        public bool $priorYear,
    ) {}
}
