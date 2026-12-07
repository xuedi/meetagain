<?php declare(strict_types=1);

namespace Plugin\Association\Sepa;

use DateTimeImmutable;

final readonly class StatementLine
{
    public function __construct(
        public ?string $bankReference,
        public DateTimeImmutable $bookedOn,
        public ?DateTimeImmutable $valueOn,
        public int $amount,
        public string $currency,
        public ?string $counterpartyName,
        public ?string $counterpartyIban,
        public ?string $remittance,
        public ?string $endToEndId,
        public ?string $mandateReference,
        public ?string $returnReason,
        public bool $reversal,
    ) {}

    public function fingerprint(): string
    {
        if ($this->bankReference !== null && $this->bankReference !== '') {
            return hash('sha256', 'ref|' . $this->bankReference);
        }

        return hash('sha256', implode('|', [
            $this->bookedOn->format('Y-m-d'),
            (string) $this->amount,
            $this->currency,
            (string) $this->counterpartyName,
            (string) $this->counterpartyIban,
            (string) $this->remittance,
            (string) $this->endToEndId,
        ]));
    }
}
