<?php declare(strict_types=1);

namespace Module\Geo\Contract;

final readonly class CityView
{
    public function __construct(
        public int $id,
        public int $geonameId,
        public string $slug,
        public string $countryIso2,
        public string $name,
        public string $countryName,
        public float $latitude,
        public float $longitude,
        public string $timezone,
        public int $population,
        public ?string $stateName = null,
    ) {}

    public function label(): string
    {
        $parts = [$this->name];
        if ($this->stateName !== null && $this->stateName !== $this->name) {
            $parts[] = $this->stateName;
        }
        $parts[] = $this->countryName;

        return implode(', ', $parts);
    }
}
