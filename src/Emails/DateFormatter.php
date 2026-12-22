<?php declare(strict_types=1);

namespace App\Emails;

use App\DateFormat\Kind;
use App\DateFormat\Preference;
use App\Service\Config\LanguageTags;
use Module\Email\Contract\DateFormatterInterface;
use Module\Email\Contract\DateKind;
use Module\Email\Contract\DateValue;
use Override;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(DateFormatterInterface::class)]
readonly class DateFormatter implements DateFormatterInterface
{
    public function __construct(
        private Preference $preference,
        private LanguageTags $languageTags,
    ) {}

    #[Override]
    public function format(DateValue $date, string $locale, ?string $recipient, ?string $scopeId): string
    {
        $styles = $recipient === null ? $this->preference->current() : $this->preference->forRecipient($recipient, $scopeId);
        $kind = match ($date->kind) {
            DateKind::Date => Kind::Date,
            DateKind::DateTime => Kind::DateTime,
            DateKind::Time => Kind::Time,
        };

        return $styles->format($date->value, $kind, $this->languageTags->intlLocale($locale));
    }
}
