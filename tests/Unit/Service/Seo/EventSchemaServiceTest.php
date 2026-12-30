<?php declare(strict_types=1);

namespace Tests\Unit\Service\Seo;

use App\Entity\Event;
use App\Entity\Host;
use App\Entity\Image;
use App\Entity\Location;
use App\Publisher\OrganizationSchema\OrganizationSchemaProviderInterface;
use App\Repository\EventCanonicalRootRepository;
use App\Repository\EventRepository;
use App\Service\Config\ConfigService;
use App\Service\Event\ShareService;
use App\Service\Seo\EventCanonicalResolver;
use App\Service\Seo\EventSchemaService;
use App\Service\Seo\UrlOwnerService;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Tests\Unit\Stubs\BuildsAddresses;

class EventSchemaServiceTest extends TestCase
{
    use BuildsAddresses;

    private const string CANONICAL_URL = 'https://meetagain.org/en/events/foo';
    private const string PLATFORM_HOST = 'https://meetagain.org';
    private const string NOW = '2026-04-01T09:00:00+00:00';
    private const string EVENT_START = '2026-05-01T10:00:00+00:00';

    public function testFullyPopulatedEventEmitsAllFiveRecommendedFields(): void
    {
        // Arrange
        $event = $this->makeEvent(title: 'Coffee chat', teaser: 'Meet up for coffee in the park', previewImageHash: 'abc123', hostName: 'Berlin Crew');
        $subject = $this->makeService();

        // Act
        $schema = $subject->buildSchema($event, self::CANONICAL_URL, 'en');

        // Assert
        static::assertArrayHasKey('description', $schema);
        static::assertNotEmpty($schema['description']);
        static::assertArrayHasKey('image', $schema);
        static::assertNotEmpty($schema['image']);
        static::assertArrayHasKey('eventStatus', $schema);
        static::assertNotEmpty($schema['eventStatus']);
        static::assertArrayHasKey('organizer', $schema);
        static::assertNotEmpty($schema['organizer']);
        static::assertArrayHasKey('performer', $schema);
        static::assertNotEmpty($schema['performer']);
    }

    public function testMinimalEventStillEmitsAllFiveRecommendedFieldsViaFallbacks(): void
    {
        // Arrange
        $event = $this->makeEvent(title: 'Coffee chat');
        $subject = $this->makeService();

        // Act
        $schema = $subject->buildSchema($event, self::CANONICAL_URL, 'en');

        // Assert
        static::assertSame('Coffee chat', $schema['description'], 'description falls back to title');
        static::assertSame([self::PLATFORM_HOST . '/images/locations/default.jpg'], $schema['image'], 'image falls back to default static asset');
        static::assertSame('https://schema.org/EventScheduled', $schema['eventStatus']);
        static::assertSame('MeetAgain', $schema['organizer']['name'], 'organizer falls back to platform org');
        static::assertSame($schema['organizer'], $schema['performer'], 'performer mirrors organizer when no host');
    }

    #[TestWith(['de', 'München'])]
    #[TestWith(['en', 'Munich'])]
    public function testTheAddressNamesTheCityInTheRequestedLanguage(string $locale, string $city): void
    {
        // Arrange
        $location = new Location()
            ->setName('Studio')
            ->setStreet('Marienplatz 1')
            ->setPostcode('80331')
            ->setCityId(self::MUNICH);
        $subject = $this->makeService();

        // Act
        $schema = $subject->buildSchema($this->makeEvent('Board games night', location: $location), self::CANONICAL_URL, $locale);

        // Assert
        static::assertSame($city, $schema['location']['address']['addressLocality']);
    }

    public function testEventStatusReflectsCancellation(): void
    {
        // Arrange
        $event = $this->makeEvent(title: 'Coffee chat', canceled: true);
        $subject = $this->makeService();

        // Act
        $schema = $subject->buildSchema($event, self::CANONICAL_URL, 'en');

        // Assert
        static::assertSame('https://schema.org/EventCancelled', $schema['eventStatus']);
    }

    public function testUpcomingEventEmitsFreeOfferWithFullOfferFields(): void
    {
        // Arrange
        $event = $this->makeEvent(title: 'Coffee chat', createdAt: '2026-03-01T08:00:00+00:00');
        $subject = $this->makeService();

        // Act
        $schema = $subject->buildSchema($event, self::CANONICAL_URL, 'en');

        // Assert
        static::assertSame(
            [
                '@type' => 'Offer',
                'url' => self::CANONICAL_URL,
                'price' => '0',
                'priceCurrency' => 'EUR',
                'availability' => 'https://schema.org/InStock',
                'validFrom' => '2026-03-01T08:00:00+00:00',
            ],
            $schema['offers'],
        );
    }

    public function testOfferValidFromFallsBackToStartWhenCreatedAtMissing(): void
    {
        // Arrange
        $event = $this->makeEvent(title: 'Coffee chat');
        $subject = $this->makeService();

        // Act
        $schema = $subject->buildSchema($event, self::CANONICAL_URL, 'en');

        // Assert
        static::assertSame(self::EVENT_START, $schema['offers']['validFrom']);
    }

    public function testOfferIsSoldOutWhenEventIsCanceled(): void
    {
        // Arrange
        $event = $this->makeEvent(title: 'Coffee chat', canceled: true);
        $subject = $this->makeService();

        // Act
        $schema = $subject->buildSchema($event, self::CANONICAL_URL, 'en');

        // Assert
        static::assertSame('https://schema.org/SoldOut', $schema['offers']['availability']);
    }

    public function testOfferIsSoldOutWhenEventAlreadyStarted(): void
    {
        // Arrange
        $event = $this->makeEvent(title: 'Coffee chat', start: '2026-03-15T10:00:00+00:00');
        $subject = $this->makeService();

        // Act
        $schema = $subject->buildSchema($event, self::CANONICAL_URL, 'en');

        // Assert
        static::assertSame('https://schema.org/SoldOut', $schema['offers']['availability']);
    }

    public function testOrganizerUsesEventHostWhenPresent(): void
    {
        // Arrange
        $event = $this->makeEvent(title: 'Coffee chat', hostName: 'Berlin Crew');
        $subject = $this->makeService();

        // Act
        $schema = $subject->buildSchema($event, self::CANONICAL_URL, 'en');

        // Assert
        static::assertSame('Organization', $schema['organizer']['@type']);
        static::assertSame('Berlin Crew', $schema['organizer']['name']);
        static::assertSame($schema['organizer'], $schema['performer'], 'performer mirrors event-host organizer');
    }

    public function testOrganizerEmitsArrayWhenMultipleHosts(): void
    {
        // Arrange
        $hostA = new Host();
        $hostA->setName('Berlin Crew');
        $hostB = new Host();
        $hostB->setName('Munich Crew');
        $event = $this->makeEvent(title: 'Coffee chat', hosts: new ArrayCollection([$hostA, $hostB]));

        $subject = $this->makeService();

        // Act
        $schema = $subject->buildSchema($event, self::CANONICAL_URL, 'en');

        // Assert
        static::assertCount(2, $schema['organizer']);
        static::assertSame('Berlin Crew', $schema['organizer'][0]['name']);
        static::assertSame('Munich Crew', $schema['organizer'][1]['name']);
    }

    public function testImagePrefersPreviewImageWhenAvailable(): void
    {
        // Arrange
        $event = $this->makeEvent(title: 'Coffee chat', previewImageHash: 'abc123');
        $subject = $this->makeService();

        // Act
        $schema = $subject->buildSchema($event, self::CANONICAL_URL, 'en');

        // Assert
        static::assertSame([self::PLATFORM_HOST . '/images/thumbnails/abc123_600x400.webp'], $schema['image']);
    }

    public function testImageAndOrganizerFollowTheCanonicalOrigin(): void
    {
        // Arrange
        $event = $this->makeEvent(title: 'Coffee chat', previewImageHash: 'abc123', hostName: 'Berlin Crew');
        $subject = $this->makeService();

        // Act
        $schema = $subject->buildSchema($event, 'https://group.example.org/en/event/9', 'en');

        // Assert
        static::assertSame(['https://group.example.org/images/thumbnails/abc123_600x400.webp'], $schema['image']);
        static::assertSame('https://group.example.org', $schema['organizer']['url']);
    }

    public function testImageUsesProviderLogoWhenNoPreviewImage(): void
    {
        // Arrange
        $event = $this->makeEvent(title: 'Coffee chat');
        $logoUrl = 'https://cdn.example.com/logo.png';
        $providerOrg = [
            '@type' => 'Organization',
            'name' => 'Sponsor Org',
            'url' => 'https://example.com',
            'logo' => $logoUrl,
        ];
        $subject = $this->makeService(providerOrg: $providerOrg);

        // Act
        $schema = $subject->buildSchema($event, self::CANONICAL_URL, 'en');

        // Assert
        static::assertSame([$logoUrl], $schema['image']);
    }

    public function testDescriptionPrefersTeaserOverDescription(): void
    {
        // Arrange
        $event = $this->makeEvent(title: 'Coffee chat', teaser: 'Short teaser text', description: '<p>Long description body</p>');
        $subject = $this->makeService();

        // Act
        $schema = $subject->buildSchema($event, self::CANONICAL_URL, 'en');

        // Assert
        static::assertSame('Short teaser text', $schema['description']);
    }

    public function testDescriptionFallsBackToStrippedDescription(): void
    {
        // Arrange
        $event = $this->makeEvent(title: 'Coffee chat', description: '<p>Long description body</p>');
        $subject = $this->makeService();

        // Act
        $schema = $subject->buildSchema($event, self::CANONICAL_URL, 'en');

        // Assert
        static::assertSame('Long description body', $schema['description']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function localeProvider(): array
    {
        return [
            'english' => ['en'],
            'german' => ['de'],
            'chinese' => ['zh'],
        ];
    }

    #[DataProvider('localeProvider')]
    public function testTitleIsLocaleSpecific(string $locale): void
    {
        // Arrange
        $titles = ['en' => 'Coffee chat', 'de' => 'Kaffeerunde', 'zh' => '咖啡聚会'];
        $event = $this->createStub(Event::class);
        $event->method('getStart')->willReturn(new DateTimeImmutable('2026-05-01T10:00:00+00:00'));
        $event->method('getStop')->willReturn(null);
        $event->method('isCanceled')->willReturn(false);
        $event->method('getPreviewImage')->willReturn(null);
        $event->method('getLocation')->willReturn(null);
        $event->method('getHost')->willReturn(new ArrayCollection());
        $event->method('getTitle')->willReturnCallback(static fn(string $l): string => $titles[$l] ?? '');
        $event->method('getTeaser')->willReturn('');
        $event->method('getDescription')->willReturn('');

        $subject = $this->makeService();

        // Act
        $schema = $subject->buildSchema($event, self::CANONICAL_URL, $locale);

        // Assert
        static::assertSame($titles[$locale], $schema['name']);
        static::assertSame($titles[$locale], $schema['description']);
    }

    /**
     * @param array<string, mixed>|null $providerOrg
     */
    private function makeService(?array $providerOrg = null): EventSchemaService
    {
        $configService = $this->createStub(ConfigService::class);
        $configService->method('getHost')->willReturn(self::PLATFORM_HOST);

        $providers = [];
        if ($providerOrg !== null) {
            $provider = $this->createStub(OrganizationSchemaProviderInterface::class);
            $provider->method('getOrganizationSchema')->willReturn($providerOrg);
            $providers[] = $provider;
        }

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator
            ->method('generate')
            ->willReturnCallback(static fn(string $route, array $parameters): string => sprintf('/%s/event/%d', $parameters['_locale'], $parameters['id']));
        $shareService = new ShareService(new UrlOwnerService($configService, []), $urlGenerator, $this->addresses(), new ArrayAdapter());
        $resolver = new EventCanonicalResolver($this->createStub(EventRepository::class), $this->createStub(EventCanonicalRootRepository::class));

        return new EventSchemaService(
            $configService,
            $providers,
            new MockClock(new DateTimeImmutable(self::NOW)),
            $resolver,
            $shareService,
            $this->addresses(),
        );
    }

    private function makeEvent(
        string $title,
        string $teaser = '',
        string $description = '',
        ?string $previewImageHash = null,
        ?string $hostName = null,
        bool $canceled = false,
        ?ArrayCollection $hosts = null,
        string $start = self::EVENT_START,
        ?string $createdAt = null,
        ?Location $location = null,
    ): Event {
        $event = $this->createStub(Event::class);
        $event->method('getStart')->willReturn(new DateTimeImmutable($start));
        $event->method('getCreatedAt')->willReturn($createdAt === null ? null : new DateTimeImmutable($createdAt));
        $event->method('getStop')->willReturn(null);
        $event->method('isCanceled')->willReturn($canceled);
        $event->method('getLocation')->willReturn($location);
        $event->method('getTitle')->willReturn($title);
        $event->method('getTeaser')->willReturn($teaser);
        $event->method('getDescription')->willReturn($description);

        if ($previewImageHash !== null) {
            $image = $this->createStub(Image::class);
            $image->method('getHash')->willReturn($previewImageHash);
            $event->method('getPreviewImage')->willReturn($image);
        } else {
            $event->method('getPreviewImage')->willReturn(null);
        }

        if ($hosts === null) {
            $hosts = new ArrayCollection();
            if ($hostName !== null) {
                $host = new Host();
                $host->setName($hostName);
                $hosts->add($host);
            }
        }
        $event->method('getHost')->willReturn($hosts);

        return $event;
    }

    public function testSiblingSchemasCarryEachOccurrencesOwnDateAndUrl(): void
    {
        // Arrange
        $sibling = $this->makeEvent(title: 'Coffee chat', start: '2026-05-08T10:00:00+00:00');
        $subject = $this->makeService();

        // Act
        $schemas = $subject->buildSiblingSchemas([$sibling], 'de');

        // Assert
        static::assertCount(1, $schemas);
        static::assertSame('2026-05-08T10:00:00+00:00', $schemas[0]['startDate']);
        static::assertSame(self::PLATFORM_HOST . '/de/event/0', $schemas[0]['url']);
    }

    public function testUpcomingEventLooksUpNoSiblings(): void
    {
        // Arrange
        $event = $this->makeEvent(title: 'Coffee chat');
        $subject = $this->makeService();

        // Act & Assert
        static::assertSame([], $subject->findUpcomingSiblings($event, 'en'));
    }
}
