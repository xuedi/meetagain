<?php declare(strict_types=1);

namespace App\Twig;

use App\DateFormat\DateStyle;
use App\DateFormat\Kind;
use App\DateFormat\Preference;
use App\DateFormat\Styles;
use App\DateFormat\TimeStyle;
use App\Service\Config\LanguageTags;
use DateTimeInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Extension\CoreExtension;
use Twig\Extension\RuntimeExtensionInterface;

final readonly class DateFormatRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private Preference $preference,
        private TranslatorInterface $translator,
        private LanguageTags $languageTags,
    ) {}

    public function date(Environment $twig, DateTimeInterface|string|int|null $value, ?string $date = null): string
    {
        return $this->format($twig, $value, Kind::Date, $this->styles($date, null));
    }

    public function dateTime(Environment $twig, DateTimeInterface|string|int|null $value, ?string $date = null, ?string $time = null): string
    {
        return $this->format($twig, $value, Kind::DateTime, $this->styles($date, $time));
    }

    public function time(Environment $twig, DateTimeInterface|string|int|null $value, ?string $time = null): string
    {
        return $this->format($twig, $value, Kind::Time, $this->styles(null, $time));
    }

    /**
     * @return array{date: string, datetime: string, time: string, time24hr: bool, placeholderDate: string, placeholderDatetime: string, placeholderTime: string}
     */
    public function pickerFormats(): array
    {
        $styles = $this->preference->current();

        return [
            'date' => $styles->pickerFormat(Kind::Date),
            'datetime' => $styles->pickerFormat(Kind::DateTime),
            'time' => $styles->pickerFormat(Kind::Time),
            'time24hr' => $styles->time === TimeStyle::H24,
            'placeholderDate' => $styles->placeholder(Kind::Date),
            'placeholderDatetime' => $styles->placeholder(Kind::DateTime),
            'placeholderTime' => $styles->placeholder(Kind::Time),
        ];
    }

    private function format(Environment $twig, DateTimeInterface|string|int|null $value, Kind $kind, Styles $styles): string
    {
        $converted = $twig->getExtension(CoreExtension::class)->convertDate($value);

        return $styles->format($converted, $kind, $this->languageTags->intlLocale($this->translator->getLocale()));
    }

    private function styles(?string $date, ?string $time): Styles
    {
        $current = $this->preference->current();
        $dateStyle = $date === null ? $current->date : DateStyle::from($date);
        $timeStyle = $time === null ? $current->time : TimeStyle::from($time);

        return new Styles($dateStyle, $timeStyle);
    }
}
