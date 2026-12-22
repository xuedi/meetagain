<?php declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
class RestrictionState
{
    #[ORM\Column(name: 'restricted')]
    private bool $isRestricted = false;

    #[ORM\Column(name: 'restriction_reason', type: Types::TEXT, nullable: true)]
    private ?string $reason = null;

    #[ORM\Column(name: 'restricted_at', nullable: true)]
    private ?DateTimeImmutable $since = null;

    public function isRestricted(): bool
    {
        return $this->isRestricted;
    }

    public function setRestricted(bool $isRestricted): void
    {
        $this->isRestricted = $isRestricted;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function setReason(?string $reason): void
    {
        $this->reason = $reason;
    }

    public function getSince(): ?DateTimeImmutable
    {
        return $this->since;
    }

    public function setSince(?DateTimeImmutable $since): void
    {
        $this->since = $since;
    }
}
