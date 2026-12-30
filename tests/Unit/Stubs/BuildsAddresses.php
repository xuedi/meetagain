<?php declare(strict_types=1);

namespace Tests\Unit\Stubs;

use App\Item\Location\AddressFormatter;
use Module\Geo\Contract\CityView;
use Module\Geo\Contract\DirectoryInterface;

trait BuildsAddresses
{
    private const int MUNICH = 41;

    private function addresses(): AddressFormatter
    {
        $directory = self::createStub(DirectoryInterface::class);
        $directory
            ->method('findCities')
            ->willReturnCallback(static function (array $ids, string $locale): array {
                $name = $locale === 'de' ? 'München' : 'Munich';
                $munich = new CityView(self::MUNICH, 2867714, 'munich', 'DE', $name, 'Germany', 48.14, 11.58, 'Europe/Berlin', 1_260_391);

                return in_array(self::MUNICH, $ids, true) ? [self::MUNICH => $munich] : [];
            });

        return new AddressFormatter($directory);
    }
}
