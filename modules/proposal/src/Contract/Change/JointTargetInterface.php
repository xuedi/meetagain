<?php declare(strict_types=1);

namespace Module\Proposal\Contract\Change;

/**
 * Optional on a change target: the fields of a proposal approved as a whole arrive in one call instead of one by one.
 */
interface JointTargetInterface
{
    /**
     * @param array<string, ?string> $values keyed by field, each validated before
     */
    public function applyTogether(int $targetId, array $values): void;
}
