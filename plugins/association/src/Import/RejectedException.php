<?php declare(strict_types=1);

namespace Plugin\Association\Import;

use RuntimeException;

final class RejectedException extends RuntimeException
{
    /** @param array<string, int|string> $parameters */
    public function __construct(
        string $messageKey,
        public readonly array $parameters = [],
    ) {
        parent::__construct($messageKey);
    }
}
