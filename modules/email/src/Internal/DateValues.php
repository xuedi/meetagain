<?php declare(strict_types=1);

namespace Module\Email\Internal;

use Module\Email\Contract\DateFormatterInterface;
use Module\Email\Contract\DateText;
use Module\Email\Contract\DateValue;

readonly class DateValues
{
    public function __construct(
        private DateFormatterInterface $formatter,
    ) {}

    /**
     * @param  array<array-key, mixed> $context
     * @return array<array-key, mixed>
     */
    public function format(array $context, string $locale, ?string $recipient, ?string $scopeId): array
    {
        $formatted = [];
        foreach ($context as $key => $value) {
            if ($value instanceof DateValue) {
                $formatted[$key] = $this->formatter->format($value, $locale, $recipient, $scopeId);
                continue;
            }
            if ($value instanceof DateText) {
                $formatted[$key] = $this->fill($value, $locale, $recipient, $scopeId);
                continue;
            }

            $formatted[$key] = is_array($value) ? $this->format($value, $locale, $recipient, $scopeId) : $value;
        }

        return $formatted;
    }

    private function fill(DateText $text, string $locale, ?string $recipient, ?string $scopeId): string
    {
        $replacements = [];
        foreach ($text->dates as $placeholder => $date) {
            $replacements[$placeholder] = $this->formatter->format($date, $locale, $recipient, $scopeId);
        }

        return strtr($text->text, $replacements);
    }
}
