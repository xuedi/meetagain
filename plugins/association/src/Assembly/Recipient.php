<?php declare(strict_types=1);

namespace Plugin\Association\Assembly;

use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\Member;

final readonly class Recipient
{
    public function __construct(
        public Member $member,
        public ?DeliveryChannel $channel,
        public ?string $address,
    ) {}

    public function isCovered(): bool
    {
        return $this->channel !== null;
    }
}
