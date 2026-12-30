<?php declare(strict_types=1);

namespace App\Portability;

use Module\Geo\Contract\DirectoryInterface;

readonly class Cities
{
    public const string LOCATION_KIND = 'location_cities';
    public const string USER_KIND = 'user_cities';

    private const string READER_LOCALE = 'en';

    public function __construct(
        private DirectoryInterface $directory,
    ) {}

    /**
     * @return array{city_geoname_id: int|null, city_name: string|null, country: string}
     */
    public function export(?int $cityId): array
    {
        $city = $cityId === null ? null : $this->directory->findCity($cityId, self::READER_LOCALE);

        return [
            'city_geoname_id' => $city?->geonameId,
            'city_name' => $city?->name,
            'country' => $city === null ? '' : $city->countryIso2,
        ];
    }

    public function geonameIdOf(?int $cityId): ?int
    {
        return $cityId === null ? null : $this->directory->findCity($cityId, self::READER_LOCALE)?->geonameId;
    }

    public function idOf(int $geonameId): ?int
    {
        return $this->directory->findCityByGeonameId($geonameId, self::READER_LOCALE)?->id;
    }

    /**
     * @param array<array-key, mixed> $row
     */
    public function resolve(array $row, ImportContext $context, string $kind): ?int
    {
        if (!is_int($row['city_geoname_id'] ?? null) && $this->cityText($row) === '') {
            return null;
        }

        $cityId = $this->find($row);
        $context->count($kind, $cityId === null ? Outcome::Dropped : Outcome::Matched);

        return $cityId;
    }

    /**
     * @param array<array-key, mixed> $row
     */
    public function find(array $row): ?int
    {
        $geonameId = $row['city_geoname_id'] ?? null;
        if (is_int($geonameId)) {
            return $this->idOf($geonameId);
        }

        $latitude = $row['latitude'] ?? null;
        $longitude = $row['longitude'] ?? null;

        return $this->directory->findCityNamed(
            $this->cityText($row),
            is_numeric($latitude) ? (float) $latitude : null,
            is_numeric($longitude) ? (float) $longitude : null,
            self::READER_LOCALE,
        )?->id;
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function cityText(array $row): string
    {
        return is_string($row['city'] ?? null) ? trim($row['city']) : '';
    }
}
