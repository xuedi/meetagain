<?php declare(strict_types=1);

namespace App\DateFormat;

use App\Publisher\PluginSettings\Data;
use Override;

final readonly class Config implements Data
{
    public function __construct(
        public ?DateStyle $dateStyle = null,
        public ?TimeStyle $timeStyle = null,
    ) {}

    #[Override]
    public static function fromArray(array $raw): static
    {
        $dateStyle = is_string($raw['date_style'] ?? null) ? DateStyle::tryFrom($raw['date_style']) : null;
        $timeStyle = is_string($raw['time_style'] ?? null) ? TimeStyle::tryFrom($raw['time_style']) : null;

        return new self($dateStyle, $timeStyle);
    }

    public static function fromFormData(mixed $data): self
    {
        $values = is_array($data) ? $data : [];
        $dateStyle = $values['date_style'] ?? null;
        $timeStyle = $values['time_style'] ?? null;

        return new self($dateStyle instanceof DateStyle ? $dateStyle : null, $timeStyle instanceof TimeStyle ? $timeStyle : null);
    }

    #[Override]
    public function toArray(): array
    {
        return [
            'date_style' => $this->dateStyle?->value,
            'time_style' => $this->timeStyle?->value,
        ];
    }
}
