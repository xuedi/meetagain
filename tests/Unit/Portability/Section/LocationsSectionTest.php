<?php declare(strict_types=1);

namespace Tests\Unit\Portability\Section;

use App\Entity\Event;
use App\Entity\Location;
use App\Item\Location\ValueKeeper;
use App\Portability\Cities;
use App\Portability\Outcome;
use App\Portability\Scope;
use App\Portability\Section\LocationsSection;
use App\Repository\LocationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Module\Geo\Contract\CityView;
use Module\Geo\Contract\DirectoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;

final class LocationsSectionTest extends SectionTestCase
{
    private const array CITY_IDS = ['Berlin' => 3, 'Hamburg' => 4];

    public function testALocationSurvivesTheRoundTrip(): void
    {
        // Arrange
        $source = $this->withId(new Location(), 7);
        $source->setName('Cafe Central');
        $source->setDescription('Ring twice, second courtyard.');
        $source->setStreet('Sonnenallee 92');
        $source->setPostcode('12045');
        $source->setCityId(self::CITY_IDS['Berlin']);
        $source->setLatitude('52.5200000');
        $source->setLongitude('13.4050000');
        $exported = $this->section([$this->eventAt($source)])->export(new Scope(eventIds: [1]), $this->images());
        $context = $this->context();

        // Act
        $this->section()->import($exported, $context);

        // Assert
        $location = $this->onlyPersisted(Location::class);
        static::assertSame('Cafe Central', $location->getName());
        static::assertSame('Ring twice, second courtyard.', $location->getDescription());
        static::assertSame('Sonnenallee 92', $location->getStreet());
        static::assertSame('12045', $location->getPostcode());
        static::assertSame(self::CITY_IDS['Berlin'], $location->getCityId());
        static::assertArrayNotHasKey('city', $exported[0]);
        static::assertSame('52.5200000', $location->getLatitude());
        static::assertSame('13.4050000', $location->getLongitude());
        static::assertSame($location, $context->resolveRef(Location::class, 7));
        static::assertSame(1, $context->toSummary()->get('locations', Outcome::Created));
    }

    public function testTwoEventsAtOneVenueExportItOnce(): void
    {
        // Arrange
        $venue = $this->withId(new Location(), 7);
        $venue->setName('Cafe Central');

        // Act
        $rows = $this->section([$this->eventAt($venue), $this->eventAt($venue)])->export(new Scope(eventIds: [1, 2]), $this->images());

        // Assert
        static::assertCount(1, $rows);
    }

    public function testTheVenuesOfEveryScopeEventAreExportedIncludingRecurringOccurrences(): void
    {
        // Arrange
        $repository = $this->createMock(EntityRepository::class);
        $repository
            ->expects($this->once())
            ->method('findBy')
            ->with(['id' => [1, 2]], ['id' => 'ASC'])
            ->willReturn([]);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        // Act
        $rows = new LocationsSection($em, $this->createStub(LocationRepository::class), $this->cities(), new ValueKeeper([]))->export(
            new Scope(eventIds: [1, 2]),
            $this->images(),
        );

        // Assert
        static::assertSame([], $rows);
    }

    public function testAKnownTitleMapsToTheExistingVenue(): void
    {
        // Arrange
        $existing = $this->venueIn('Berlin', '', '');
        $context = $this->context();

        // Act
        $this->section([], [$existing])->import([['ref' => 7, 'title' => 'Cafe Central']], $context);

        // Assert
        static::assertSame([], $this->persisted);
        static::assertSame($existing, $context->resolveRef(Location::class, 7));
        static::assertSame(0, $context->toSummary()->get('locations', Outcome::Created));
        static::assertSame(1, $context->toSummary()->get('locations', Outcome::Matched));
    }

    /**
     * @param array<string, string|int> $row
     */
    #[DataProvider('provideAddresses')]
    public function testANameAloneDoesNotMakeItTheSameVenue(array $row, Outcome $expected): void
    {
        // Arrange
        $existing = $this->venueIn('Berlin', 'Sonnenallee 92', '12045');
        $context = $this->context();

        // Act
        $this->section([], [$existing])->import([['ref' => 7, 'title' => 'Cafe Central', ...$row]], $context);

        // Assert
        static::assertSame(1, $context->toSummary()->get('locations', $expected));
        static::assertSame($expected === Outcome::Matched, $context->resolveRef(Location::class, 7) === $existing);
    }

    public static function provideAddresses(): iterable
    {
        yield 'the same address' => [['city' => 'Berlin', 'street' => 'Sonnenallee 92', 'postcode' => '12045'], Outcome::Matched];
        yield 'the same address written differently' => [['city' => 'berlin', 'street' => ' sonnenallee 92 ', 'postcode' => '12045'], Outcome::Matched];
        yield 'an older archive without an address' => [['city' => 'Berlin'], Outcome::Matched];
        yield 'an older archive naming another city' => [['city' => 'Hamburg'], Outcome::Created];
        yield 'an archive naming the city by its id' => [['city_geoname_id' => 300], Outcome::Matched];
        yield 'an archive naming another city by its id' => [['city_geoname_id' => 400], Outcome::Created];
        yield 'a city unknown here' => [['city' => 'Atlantis'], Outcome::Matched];
        yield 'another street' => [['city' => 'Berlin', 'street' => 'Kantstrasse 1', 'postcode' => '12045'], Outcome::Created];
        yield 'another postcode' => [['city' => 'Berlin', 'street' => 'Sonnenallee 92', 'postcode' => '10115'], Outcome::Created];
    }

    public function testTheVenueWithTheSameStreetWinsOverOneWithoutAnAddress(): void
    {
        // Arrange
        $blank = $this->venueIn('Berlin', '', '');
        $exact = $this->venueIn('Berlin', 'Sonnenallee 92', '12045');
        $context = $this->context();

        // Act
        $this->section([], [$blank, $exact])->import([
            ['ref' => 7, 'title' => 'Cafe Central', 'city' => 'Berlin', 'street' => 'Sonnenallee 92', 'postcode' => '12045'],
        ], $context);

        // Assert
        static::assertSame($exact, $context->resolveRef(Location::class, 7));
    }

    public function testOnlyACreatedVenueCountsItsCity(): void
    {
        // Arrange
        $context = $this->context();

        // Act
        $this->section([], [$this->venueIn('Berlin', '', '')])->import([
            ['ref' => 7, 'title' => 'Cafe Central', 'city' => 'Berlin'],
            ['ref' => 8, 'title' => 'Cafe Central', 'city' => 'Hamburg'],
        ], $context);

        // Assert
        static::assertSame(1, $context->toSummary()->get(Cities::LOCATION_KIND, Outcome::Matched));
        static::assertSame(self::CITY_IDS['Hamburg'], $this->onlyPersisted(Location::class)->getCityId());
    }

    /**
     * @param list<Event> $events
     * @param list<Location> $existing
     */
    private function section(array $events = [], array $existing = []): LocationsSection
    {
        $repository = $this->createStub(LocationRepository::class);
        $repository->method('findBy')->willReturn($existing);

        return new LocationsSection($this->entityManager($events), $repository, $this->cities(), new ValueKeeper([]));
    }

    private function venueIn(string $city, string $street, string $postcode): Location
    {
        $venue = new Location();
        $venue->setName('Cafe Central');
        $venue->setCityId(self::CITY_IDS[$city]);
        $venue->setStreet($street);
        $venue->setPostcode($postcode);

        return $venue;
    }

    private function eventAt(Location $location): Event
    {
        $event = new Event();
        $event->setLocation($location);

        return $event;
    }

    private function cities(): Cities
    {
        $views = [];
        foreach (self::CITY_IDS as $name => $id) {
            $views[$name] = new CityView($id, $id * 100, strtolower($name), 'DE', $name, 'Germany', 0.0, 0.0, 'Europe/Berlin', 1);
        }
        $byId = array_column($views, null, 'id');
        $byGeonameId = array_column($views, null, 'geonameId');

        $directory = $this->createStub(DirectoryInterface::class);
        $directory->method('findCity')->willReturnCallback(static fn(int $id): ?CityView => $byId[$id] ?? null);
        $directory->method('findCityByGeonameId')->willReturnCallback(static fn(int $id): ?CityView => $byGeonameId[$id] ?? null);
        $directory->method('findCityNamed')->willReturnCallback(static fn(string $name): ?CityView => $views[ucfirst($name)] ?? null);

        return new Cities($directory);
    }
}
