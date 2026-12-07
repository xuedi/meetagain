<?php declare(strict_types=1);

namespace Plugin\Association\Sepa;

use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\Debit;
use Plugin\Association\Entity\Member;

final readonly class Candidates
{
    /**
     * @param array<string, Debit> $debits end-to-end id => exported debit
     * @param list<array{charge: Charge, open: int}> $outstanding
     * @param array<string, Member> $payersByIban normalised IBAN => payer
     * @param list<Member> $members
     */
    public function __construct(
        public array $debits,
        public array $outstanding,
        public array $payersByIban,
        public array $members,
    ) {}
}
