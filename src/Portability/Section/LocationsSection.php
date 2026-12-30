<?php declare(strict_types=1);

namespace App\Portability\Section;

use App\Entity\Event;
use App\Entity\Location;
use App\Entity\User;
use App\Item\Location\ValueKeeper;
use App\Portability\Cities;
use App\Portability\ImageWriterInterface;
use App\Portability\ImportContext;
use App\Portability\Outcome;
use App\Portability\PurgeContext;
use App\Portability\Scope;
use App\Portability\SectionInterface;
use App\Repository\LocationRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;

readonly class LocationsSection implements SectionInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private LocationRepository $locationRepository,
        private Cities $cities,
        private ValueKeeper $valueKeeper,
    ) {}

    #[Override]
    public function getKey(): string
    {
        return 'locations';
    }

    #[Override]
    public function getOrder(): int
    {
        return 10;
    }

    #[Override]
    public function export(Scope $scope, ImageWriterInterface $images): array
    {
        if ($scope->eventIds === []) {
            return [];
        }

        $rows = [];
        foreach ($this->em->getRepository(Event::class)->findBy(['id' => $scope->eventIds], ['id' => 'ASC']) as $event) {
            $location = $event->getLocation();
            if (!$location instanceof Location) {
                continue;
            }

            $locationId = (int) $location->getId();
            if (isset($rows[$locationId])) {
                continue;
            }

            $location = $this->valueKeeper->find($locationId)?->getOriginal($locationId) ?? $location;
            $rows[$locationId] = [
                'ref' => $locationId,
                'title' => $location->getName(),
                'description' => $location->getDescription(),
                'street' => $location->getStreet(),
                'postcode' => $location->getPostcode(),
                'latitude' => $location->getLatitude(),
                'longitude' => $location->getLongitude(),
                'city' => $location->getCity(),
                ...$this->cities->export($location->getCityId()),
            ];
        }

        return array_values($rows);
    }

    #[Override]
    public function import(array $rows, ImportContext $context): void
    {
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $title = (string) ($row['title'] ?? '');
            $location = $this->findLocation($title, $row);
            if ($location instanceof Location) {
                $context->count($this->getKey(), Outcome::Matched);
            } else {
                $location = $this->createLocation($row, $title, $context->getSystemUser());
                $location->setCityId($this->cities->resolve($row, $context, Cities::LOCATION_KIND));
                $context->count($this->getKey(), Outcome::Created);
            }

            $context->mapRef(Location::class, (int) ($row['ref'] ?? 0), $location);
        }
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function findLocation(string $title, array $row): ?Location
    {
        $street = $this->normalized($row['street'] ?? null);
        $match = null;
        foreach ($this->locationRepository->findBy(['name' => $title], ['id' => 'ASC']) as $candidate) {
            $isSameAddress =
                $this->agrees($candidate->getStreet(), $row['street'] ?? null)
                && $this->agrees($candidate->getPostcode(), $row['postcode'] ?? null)
                && $this->agrees($candidate->getCity(), $row['city'] ?? null);
            if (!$isSameAddress) {
                continue;
            }
            if ($this->normalized($candidate->getStreet()) === $street) {
                return $candidate;
            }
            $match ??= $candidate;
        }

        return $match;
    }

    private function agrees(?string $stored, mixed $archived): bool
    {
        $known = $this->normalized($stored);
        $given = $this->normalized($archived);

        return $known === '' || $given === '' || $known === $given;
    }

    private function normalized(mixed $value): string
    {
        return is_string($value) ? mb_strtolower(trim($value)) : '';
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function createLocation(array $row, string $title, User $owner): Location
    {
        $latitude = $row['latitude'] ?? null;
        $longitude = $row['longitude'] ?? null;

        $location = new Location();
        $location->setName($title !== '' ? $title : 'Unknown');
        $location->setDescription((string) ($row['description'] ?? ''));
        $location->setStreet((string) ($row['street'] ?? ''));
        $location->setCity((string) ($row['city'] ?? ''));
        $location->setPostcode((string) ($row['postcode'] ?? ''));
        $location->setUser($owner);
        $location->setCreatedAt(new DateTimeImmutable());
        $location->setLatitude($latitude !== null ? (string) $latitude : null);
        $location->setLongitude($longitude !== null ? (string) $longitude : null);

        $this->em->persist($location);

        return $location;
    }

    #[Override]
    public function purge(PurgeContext $context): void
    {
        $this->em->createQuery('DELETE App\Entity\Location e')->execute();
    }
}
