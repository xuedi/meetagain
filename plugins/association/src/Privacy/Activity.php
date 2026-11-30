<?php declare(strict_types=1);

namespace Plugin\Association\Privacy;

final readonly class Activity
{
    public function __construct(
        public string $nameKey,
        public string $purposeKey,
        public string $subjectsKey,
        public string $categoriesKey,
        public LegalBasis $basis,
        public string $retentionKey,
    ) {}
}
