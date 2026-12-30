<?php declare(strict_types=1);

namespace App\Twig;

use App\Item\Location\AddressFormatter;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\RuntimeExtensionInterface;

final readonly class CityRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private AddressFormatter $addresses,
        private TranslatorInterface $translator,
    ) {}

    public function name(?int $cityId): string
    {
        return $this->addresses->cityName($cityId, $this->translator->getLocale());
    }
}
