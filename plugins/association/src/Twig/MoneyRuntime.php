<?php declare(strict_types=1);

namespace Plugin\Association\Twig;

use NumberFormatter;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\RuntimeExtensionInterface;

final readonly class MoneyRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {}

    public function format(int $minorUnits, string $currency = 'EUR', ?string $locale = null): string
    {
        $formatter = new NumberFormatter($locale ?? $this->translator->getLocale(), NumberFormatter::CURRENCY);
        $formatted = $formatter->formatCurrency($minorUnits / 100, $currency);

        return $formatted === false ? sprintf('%.2f %s', $minorUnits / 100, $currency) : $formatted;
    }
}
