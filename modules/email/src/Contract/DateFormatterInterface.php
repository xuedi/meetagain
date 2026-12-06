<?php declare(strict_types=1);

namespace Module\Email\Contract;

/**
 * Turns a date in a mail context into the text the recipient reads. A null recipient means the
 * person previewing the mail; a null scope id means the install-wide default.
 */
interface DateFormatterInterface
{
    public function format(DateValue $date, string $locale, ?string $recipient, ?string $scopeId): string;
}
