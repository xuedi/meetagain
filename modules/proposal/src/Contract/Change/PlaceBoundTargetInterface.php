<?php declare(strict_types=1);

namespace Module\Proposal\Contract\Change;

/**
 * Optional on a change target: a place-bound proposal is reviewed only in the place it was made, as captured by the
 * scope provider. A proposal without a captured place stays reviewable everywhere.
 */
interface PlaceBoundTargetInterface
{
    public function isPlaceBound(int $targetId): bool;
}
