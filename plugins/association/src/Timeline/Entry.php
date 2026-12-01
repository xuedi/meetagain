<?php declare(strict_types=1);

namespace Plugin\Association\Timeline;

use DateTimeImmutable;
use Plugin\Association\Entity\Bulletin;
use Symfony\Component\Translation\TranslatableMessage;

final readonly class Entry
{
    public function __construct(
        public DateTimeImmutable $date,
        public string $icon,
        public TranslatableMessage $message,
        public ?Bulletin $bulletin = null,
    ) {}
}
