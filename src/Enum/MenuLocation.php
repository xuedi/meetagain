<?php declare(strict_types=1);

namespace App\Enum;

enum MenuLocation: int
{
    case TopBar = 0;
    case BottomCol1 = 1;
    case BottomCol2 = 2;
    case BottomCol3 = 3;
    case BottomCol4 = 4;

    /** @return array<string, string> */
    public static function getChoices(): array
    {
        $choices = [];
        foreach (self::cases() as $case) {
            $choices['admin_cms.menu_location_' . strtolower($case->name)] = $case->value;
        }

        return $choices;
    }
}
