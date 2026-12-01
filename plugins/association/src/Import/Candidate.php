<?php declare(strict_types=1);

namespace Plugin\Association\Import;

use Plugin\Association\Entity\Member;
use Symfony\Component\Translation\TranslatableMessage;

final class Candidate
{
    /**
     * @var list<TranslatableMessage>
     */
    public private(set) array $errors = [];

    /**
     * @var list<TranslatableMessage>
     */
    public private(set) array $warnings = [];

    public private(set) bool $pseudonymise = false;

    public function __construct(
        public readonly int $row,
        public readonly Member $member,
        public readonly bool $numbered,
        public readonly string $typeValue,
        public readonly ?int $payerNumber,
    ) {}

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    /**
     * @param array<string, int|string|TranslatableMessage> $parameters
     */
    public function addError(string $key, array $parameters = []): void
    {
        $this->errors[] = new TranslatableMessage($key, $parameters);
    }

    public function addViolation(TranslatableMessage $violation): void
    {
        $this->errors[] = $violation;
    }

    /**
     * @param array<string, int|string|TranslatableMessage> $parameters
     */
    public function addWarning(string $key, array $parameters = []): void
    {
        $this->warnings[] = new TranslatableMessage($key, $parameters);
    }

    public function markForPseudonymisation(): void
    {
        $this->pseudonymise = true;
    }
}
