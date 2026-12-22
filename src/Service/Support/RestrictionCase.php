<?php declare(strict_types=1);

namespace App\Service\Support;

use App\Entity\SupportMessage;
use App\Service\Member\Restriction;

final readonly class RestrictionCase
{
    /**
     * @param list<SupportMessage> $messages oldest first
     */
    public function __construct(
        public Restriction $restriction,
        public bool $mayDecide,
        public array $messages,
    ) {}
}
