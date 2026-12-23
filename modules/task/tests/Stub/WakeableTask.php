<?php declare(strict_types=1);

namespace Module\Task\Tests\Stub;

use DateTimeImmutable;
use Module\Task\Contract\WakeableInterface;
use RuntimeException;

class WakeableTask extends Task implements WakeableInterface
{
    public const string WAKEABLE = 'stub-wakeable';

    public ?DateTimeImmutable $due = null;
    public ?DateTimeImmutable $askedAfter = null;
    public bool $nextDueFails = false;

    public function __construct()
    {
        parent::__construct(self::WAKEABLE);
    }

    public function nextDue(DateTimeImmutable $after): ?DateTimeImmutable
    {
        $this->askedAfter = $after;
        if ($this->nextDueFails) {
            throw new RuntimeException('no idea');
        }

        return $this->due;
    }
}
