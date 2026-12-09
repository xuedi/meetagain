<?php declare(strict_types=1);

namespace Plugin\Association\Sepa;

use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\Debit;
use Plugin\Association\Entity\Member;

final readonly class Decision
{
    public const string DEBIT = 'debit';
    public const string RETURN = 'return';
    public const string REFERENCE = 'reference';
    public const string SUGGESTION = 'suggestion';
    public const string NONE = 'none';

    /**
     * @param list<array{charge: Charge, amount: int}> $allocations
     */
    public function __construct(
        public string $kind,
        public ?Debit $debit = null,
        public array $allocations = [],
        public ?Member $payer = null,
    ) {}
}
