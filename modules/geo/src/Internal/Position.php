<?php declare(strict_types=1);

namespace Module\Geo\Internal;

final readonly class Position
{
    private const int EARTH_RADIUS_KM = 6371;

    public function __construct(
        private float $latitude,
        private float $longitude,
    ) {}

    public function kmTo(float $latitude, float $longitude): float
    {
        $latitudeDelta = deg2rad($latitude - $this->latitude);
        $longitudeDelta = deg2rad($longitude - $this->longitude);
        $haversine = sin($latitudeDelta / 2) ** 2 + (cos(deg2rad($this->latitude)) * cos(deg2rad($latitude)) * (sin($longitudeDelta / 2) ** 2));

        return 2 * self::EARTH_RADIUS_KM * asin(min(1.0, sqrt($haversine)));
    }
}
