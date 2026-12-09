<?php declare(strict_types=1);

namespace Plugin\Association\Sepa;

use DateTimeImmutable;
use Plugin\Association\Entity\SequenceType;

final readonly class Transaction
{
    public function __construct(
        public string $endToEndId,
        public int $amount,
        public string $mandateReference,
        public DateTimeImmutable $signedOn,
        public SequenceType $sequence,
        public string $debtorName,
        public string $debtorIban,
        public ?string $debtorBic,
        public string $remittance,
        public ?string $street = null,
        public ?string $postalCode = null,
        public ?string $city = null,
    ) {}
}
