<?php declare(strict_types=1);

namespace App\DataHotfix\Hotfixes;

use App\DataHotfix\DataHotfixInterface;
use App\DateFormat\Config;
use App\DateFormat\DateStyle;
use App\DateFormat\Preference;
use App\DateFormat\TimeStyle;
use App\Repository\ConfigRepository;
use Override;

readonly class MoveDateFormatToSettings implements DataHotfixInterface
{
    private const string LEGACY_KEY = 'date_format';

    public function __construct(
        private ConfigRepository $configRepository,
        private Preference $preference,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return '2026_12_06_move_date_format_to_settings';
    }

    #[Override]
    public function execute(): void
    {
        if ($this->preference->record(null) instanceof Config) {
            return;
        }

        $legacy = $this->configRepository->findOneBy(['name' => self::LEGACY_KEY])?->getValue();
        $record = $this->map((string) $legacy);
        if ($record instanceof Config) {
            $this->preference->save($record, null);
        }
    }

    public function map(string $legacyFormat): ?Config
    {
        return match ($legacyFormat) {
            'Y-m-d H:i' => new Config(DateStyle::Iso, TimeStyle::H24),
            'd.m.Y H:i' => new Config(DateStyle::Dotted, TimeStyle::H24),
            'd/m/Y H:i' => new Config(DateStyle::SlashDayFirst, TimeStyle::H24),
            'm/d/Y h:i A' => new Config(DateStyle::SlashMonthFirst, TimeStyle::H12),
            default => null,
        };
    }
}
