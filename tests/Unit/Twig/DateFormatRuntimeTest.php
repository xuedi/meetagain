<?php declare(strict_types=1);

namespace Tests\Unit\Twig;

use App\DateFormat\DateStyle;
use App\DateFormat\Preference;
use App\DateFormat\Styles;
use App\DateFormat\TimeStyle;
use App\Service\Config\LanguageTags;
use App\Twig\DateFormatRuntime;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Extension\CoreExtension;
use Twig\Loader\ArrayLoader;
use ValueError;

class DateFormatRuntimeTest extends TestCase
{
    public function testTheFiltersUseTheReadersStyles(): void
    {
        // Arrange
        $runtime = $this->runtime('en');

        // Act
        $formatted = $runtime->dateTime($this->twig(), $this->sample());

        // Assert
        static::assertSame('30.12.2025 02:30 PM', $formatted);
    }

    public function testAPinnedDateStyleKeepsTheReadersTimeStyle(): void
    {
        // Arrange
        $runtime = $this->runtime('de');

        // Act
        $formatted = $runtime->dateTime($this->twig(), $this->sample(), date: 'iso');

        // Assert
        static::assertSame('2025-12-30 02:30 PM', $formatted);
    }

    public function testAPinnedWrittenStyleFollowsThePageLanguage(): void
    {
        // Arrange
        $runtime = $this->runtime('de');

        // Act
        $formatted = $runtime->dateTime($this->twig(), $this->sample(), date: 'written', time: 'h24');

        // Assert
        static::assertSame('30. Dezember 2025 um 14:30', $formatted);
    }

    public function testAPinnedTimeStyleApplies(): void
    {
        // Arrange
        $runtime = $this->runtime('en');

        // Act
        $formatted = $runtime->time($this->twig(), $this->sample(), time: 'h24');

        // Assert
        static::assertSame('14:30', $formatted);
    }

    public function testAnUnknownStyleFailsLoudly(): void
    {
        // Arrange
        $runtime = $this->runtime('en');

        // Assert
        $this->expectException(ValueError::class);

        // Act
        $runtime->date($this->twig(), $this->sample(), date: 'fancy');
    }

    private function runtime(string $locale): DateFormatRuntime
    {
        $preference = $this->createStub(Preference::class);
        $preference->method('current')->willReturn(new Styles(DateStyle::Dotted, TimeStyle::H12));
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('getLocale')->willReturn($locale);

        return new DateFormatRuntime($preference, $translator, new LanguageTags());
    }

    private function twig(): Environment
    {
        $twig = new Environment(new ArrayLoader());
        $twig->getExtension(CoreExtension::class)->setTimezone('UTC');

        return $twig;
    }

    private function sample(): DateTimeImmutable
    {
        return new DateTimeImmutable('2025-12-30 14:30:00 UTC');
    }
}
