<?php declare(strict_types=1);

namespace App\Twig;

use App\Enum\EventInterval;
use App\Service\Event\RecurrenceDescriber;
use DateTimeInterface;
use Twig\Extension\RuntimeExtensionInterface;

final readonly class RecurrenceRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private RecurrenceDescriber $describer,
    ) {}

    public function recurrenceLabel(?EventInterval $rule, ?string $ruleSpec, ?DateTimeInterface $anchor = null): string
    {
        return $this->describer->label($rule, $ruleSpec, $anchor);
    }
}
