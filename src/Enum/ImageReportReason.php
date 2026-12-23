<?php declare(strict_types=1);

namespace App\Enum;

enum ImageReportReason: int
{
    case Privacy = 1;
    case Copyright = 2;
    case Inappropriate = 3;
    case Irrelevant = 4;

    public function label(): string
    {
        return 'report.reason_' . strtolower($this->name);
    }

    /** @return array<string, self> */
    public static function getChoices(): array
    {
        $choices = [];
        foreach (self::cases() as $case) {
            $choices['report.reason_' . strtolower($case->name)] = $case;
        }

        return $choices;
    }
}
