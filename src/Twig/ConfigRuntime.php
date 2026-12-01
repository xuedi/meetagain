<?php declare(strict_types=1);

namespace App\Twig;

use App\Service\Config\ConfigService;
use App\Service\Media\ImageAttributionService;
use App\Service\Media\SiteIconResolver;
use App\Service\Media\SiteLogoResolver;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\RuntimeExtensionInterface;

final readonly class ConfigRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private ConfigService $configService,
        private SiteLogoResolver $siteLogoResolver,
        private SiteIconResolver $siteIconResolver,
        private ImageAttributionService $imageAttributionService,
        private TranslatorInterface $translator,
    ) {}

    public function getDateFormat(): string
    {
        return $this->configService->getDateFormat();
    }

    public function getDateFormatFlatpickr(): string
    {
        return $this->configService->getDateFormatFlatpickr();
    }

    public function getFooterColumnTitle(string $column): string
    {
        $title = $this->configService->getFooterColumnTitle($column, $this->translator->getLocale());

        return $title !== '' ? $title : $this->translator->trans(ConfigService::FOOTER_COLUMN_DEFAULTS[$column]);
    }

    /**
     * @return array{url: string, width: ?int, height: ?int}
     */
    public function siteLogo(): array
    {
        return $this->siteLogoResolver->resolve();
    }

    public function siteIconUrl(): ?string
    {
        return $this->siteIconResolver->url();
    }

    public function hasImageAttributions(): bool
    {
        return $this->imageAttributionService->hasAny();
    }
}
