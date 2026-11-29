<?php declare(strict_types=1);

namespace Tests\Unit\Twig;

use App\Service\Config\ConfigService;
use App\Service\Media\ImageAttributionService;
use App\Service\Media\SiteIconResolver;
use App\Service\Media\SiteLogoResolver;
use App\Twig\ConfigRuntime;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

class ConfigRuntimeTest extends TestCase
{
    private Stub&ConfigService $configServiceStub;
    private Stub&SiteLogoResolver $siteLogoResolverStub;
    private Stub&SiteIconResolver $siteIconResolverStub;
    private Stub&ImageAttributionService $imageAttributionServiceStub;
    private Stub&TranslatorInterface $translatorStub;
    private ConfigRuntime $subject;

    protected function setUp(): void
    {
        $this->configServiceStub = $this->createStub(ConfigService::class);
        $this->siteLogoResolverStub = $this->createStub(SiteLogoResolver::class);
        $this->siteIconResolverStub = $this->createStub(SiteIconResolver::class);
        $this->imageAttributionServiceStub = $this->createStub(ImageAttributionService::class);
        $this->translatorStub = $this->createStub(TranslatorInterface::class);
        $this->translatorStub->method('getLocale')->willReturn('fr');
        $this->translatorStub->method('trans')->willReturnCallback(static fn(string $key): string => 'translated ' . $key);
        $this->subject = new ConfigRuntime(
            $this->configServiceStub,
            $this->siteLogoResolverStub,
            $this->siteIconResolverStub,
            $this->imageAttributionServiceStub,
            $this->translatorStub,
        );
    }

    public function testHasImageAttributionsDelegatesToService(): void
    {
        $this->imageAttributionServiceStub->method('hasAny')->willReturn(true);

        static::assertTrue($this->subject->hasImageAttributions());
    }

    public function testAFooterTitleSetForTheLocaleWins(): void
    {
        // Arrange
        $this->configServiceStub->method('getFooterColumnTitle')->willReturnCallback(static fn(string $column, string $locale): string => $locale === 'fr'
            ? 'Aide'
            : '');

        // Act & Assert
        static::assertSame('Aide', $this->subject->getFooterColumnTitle('col1'));
    }

    public function testAnEmptyFooterTitleFallsBackToTheTranslatedDefault(): void
    {
        // Arrange
        $this->configServiceStub->method('getFooterColumnTitle')->willReturn('');

        // Act & Assert
        static::assertSame('translated ' . ConfigService::FOOTER_COLUMN_DEFAULTS['col4'], $this->subject->getFooterColumnTitle('col4'));
    }

    public function testGetDateFormatDelegatesToConfigService(): void
    {
        $this->configServiceStub->method('getDateFormat')->willReturn('d.m.Y H:i');

        static::assertSame('d.m.Y H:i', $this->subject->getDateFormat());
    }

    public function testGetDateFormatFlatpickrDelegatesToConfigService(): void
    {
        $this->configServiceStub->method('getDateFormatFlatpickr')->willReturn('d.m.Y H:i');

        static::assertSame('d.m.Y H:i', $this->subject->getDateFormatFlatpickr());
    }

    public function testSiteLogoDelegatesToResolver(): void
    {
        $logo = ['url' => '/media/logo.png', 'width' => 200, 'height' => 60];
        $this->siteLogoResolverStub->method('resolve')->willReturn($logo);

        static::assertSame($logo, $this->subject->siteLogo());
    }

    public function testSiteIconUrlDelegatesToResolver(): void
    {
        $this->siteIconResolverStub->method('url')->willReturn('/icon.png?vabc');

        static::assertSame('/icon.png?vabc', $this->subject->siteIconUrl());
    }
}
