<?php declare(strict_types=1);

namespace Plugin\Association\Sepa;

use DateTimeImmutable;

final readonly class Batch
{
    /**
     * @param list<Transaction> $transactions
     */
    public function __construct(
        public string $messageId,
        public DateTimeImmutable $createdAt,
        public string $creditorName,
        public string $creditorIban,
        public ?string $creditorBic,
        public string $creditorId,
        public DateTimeImmutable $dueOn,
        public array $transactions,
    ) {}
}
