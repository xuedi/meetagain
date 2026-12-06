<?php declare(strict_types=1);

namespace App\Twig;

use Override;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class DateFormatExtension extends AbstractExtension
{
    #[Override]
    public function getFilters(): array
    {
        return [
            new TwigFilter('display_date', [DateFormatRuntime::class, 'date'], ['needs_environment' => true]),
            new TwigFilter('display_datetime', [DateFormatRuntime::class, 'dateTime'], ['needs_environment' => true]),
            new TwigFilter('display_time', [DateFormatRuntime::class, 'time'], ['needs_environment' => true]),
        ];
    }

    #[Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('date_picker_formats', [DateFormatRuntime::class, 'pickerFormats']),
        ];
    }
}
