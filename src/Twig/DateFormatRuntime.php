<?php declare(strict_types=1);

namespace App\Twig;

use App\DateFormat\Kind;
use App\DateFormat\Preference;
use App\DateFormat\TimeStyle;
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
    ) {}

    public function date(Environment $twig, DateTimeInterface|string|int|null $date): string
    {
        return $this->format($twig, $date, Kind::Date);
    }

    public function dateTime(Environment $twig, DateTimeInterface|string|int|null $date): string
    {
        return $this->format($twig, $date, Kind::DateTime);
    }

    public function time(Environment $twig, DateTimeInterface|string|int|null $date): string
    {
        return $this->format($twig, $date, Kind::Time);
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

    private function format(Environment $twig, DateTimeInterface|string|int|null $date, Kind $kind): string
    {
        $converted = $twig->getExtension(CoreExtension::class)->convertDate($date);

        return $this->preference->current()->format($converted, $kind, $this->translator->getLocale());
    }
}
