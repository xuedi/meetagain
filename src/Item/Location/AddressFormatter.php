<?php declare(strict_types=1);

namespace App\Item\Location;

use App\Entity\Location;
use Module\Geo\Contract\DirectoryInterface;
use Override;
use Symfony\Contracts\Service\ResetInterface;

class AddressFormatter implements ResetInterface
{
    /** @var array<string, array<int, string>> */
    private array $names = [];

    public function __construct(
        private readonly DirectoryInterface $directory,
    ) {}

    /**
     * @param array<array-key, int|null> $cityIds
     */
    public function prime(array $cityIds, string $locale): void
    {
        $missing = [];
        foreach ($cityIds as $cityId) {
            if ($cityId !== null && !isset($this->names[$locale][$cityId])) {
                $missing[$cityId] = $cityId;
            }
        }
        if ($missing === []) {
            return;
        }

        $cities = $this->directory->findCities(array_values($missing), $locale);
        foreach ($missing as $cityId) {
            $this->names[$locale][$cityId] = $cities[$cityId]->name ?? '';
        }
    }

    public function cityName(?int $cityId, string $locale): string
    {
        if ($cityId === null) {
            return '';
        }
        $this->prime([$cityId], $locale);

        return $this->names[$locale][$cityId];
    }

    /**
     * @return list<string>
     */
    public function lines(Location $location, string $locale): array
    {
        $town = $location->getPostcode() . ' ' . $this->cityName($location->getCityId(), $locale);
        $lines = [];
        foreach ([$location->getName(), $location->getStreet(), $town] as $part) {
            $line = trim((string) $part);
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    #[Override]
    public function reset(): void
    {
        $this->names = [];
    }
}
