<?php declare(strict_types=1);

namespace Module\Geo\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Module\Geo\Contract\DirectoryInterface;
use Module\Geo\Internal\Slugs;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Tests\Module\Members;

final class CityControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $container = self::getContainer();
        $places = new Places($container->get(EntityManagerInterface::class), $container->get(Slugs::class));
        $germany = $places->country('DE', 'DEU', 2921044, 'Germany', 82927922, ['de' => 'Deutschland']);
        $usa = $places->country('US', 'USA', 6252001, 'United States', 327167434);
        $places->city($germany, 2950159, 'Berlin', 3426354, ['en' => 'Berlin']);
        $places->city($usa, 5083330, 'Berlin', 10051);
        $places->locate($places->city($usa, 4250542, 'Springfield', 116565), $places->state($usa, 'IL', 4896861, 'Illinois'));
        $places->locate($places->city($usa, 4409896, 'Springfield', 166810), $places->state($usa, 'MO', 4398678, 'Missouri'));
        $places->locate($places->city($germany, 2911298, 'Hamburg', 1739117), $places->state($germany, '04', 2911297, 'Hamburg'));
    }

    public function testAGuestIsSentToTheLogin(): void
    {
        // Act
        $this->client->request('GET', '/en/geo/cities?q=ber');

        // Assert
        self::assertResponseRedirects();
    }

    public function testAMemberGetsTheMatchesMostPopulousFirst(): void
    {
        // Arrange
        $this->loginMember();

        // Act
        $this->client->request('GET', '/en/geo/cities?q=ber');

        // Assert
        self::assertSame(['Berlin, Germany', 'Berlin, United States'], array_column($this->cities(), 'label'));
    }

    public function testTheSearchIsScopedToTheChosenCountry(): void
    {
        // Arrange
        $this->loginMember();

        // Act
        $this->client->request('GET', '/en/geo/cities?q=ber&country=US');

        // Assert
        self::assertSame(['US'], array_column($this->cities(), 'country'));
    }

    public function testNamesFollowThePageLocale(): void
    {
        // Arrange
        $this->loginMember();

        // Act
        $this->client->request('GET', '/de/geo/cities?q=ber&country=DE');

        // Assert
        self::assertSame(['Berlin, Deutschland'], array_column($this->cities(), 'label'));
    }

    public function testTheLabelNamesTheStateToTellCitiesOfOneNameApart(): void
    {
        // Arrange
        $this->loginMember();

        // Act
        $this->client->request('GET', '/en/geo/cities?q=spring&country=US');

        // Assert
        self::assertSame(['Springfield, Missouri, United States', 'Springfield, Illinois, United States'], array_column($this->cities(), 'label'));
    }

    public function testTheLabelLeavesOutAStateNamedLikeTheCity(): void
    {
        // Arrange
        $this->loginMember();

        // Act
        $this->client->request('GET', '/en/geo/cities?q=hamb');

        // Assert
        self::assertSame(['Hamburg, Germany'], array_column($this->cities(), 'label'));
    }

    public function testAQueryTooShortAnswersNothing(): void
    {
        // Arrange
        $this->loginMember();

        // Act
        $this->client->request('GET', '/en/geo/cities?q=b');

        // Assert
        self::assertSame([], $this->cities());
    }

    public function testWithoutAQueryACountryListsItsCitiesMostPopulousFirst(): void
    {
        // Arrange
        $this->loginMember();

        // Act
        $this->client->request('GET', '/en/geo/cities?q=&country=DE');

        // Assert
        self::assertSame(['Berlin, Germany', 'Hamburg, Germany'], array_column($this->cities(), 'label'));
        self::assertFalse($this->json()['cutOff']);
    }

    public function testACountryWithMoreCitiesThanTheLimitIsCutOffAtTheSmallest(): void
    {
        // Arrange
        $container = self::getContainer();
        $places = new Places($container->get(EntityManagerInterface::class), $container->get(Slugs::class));
        $france = $places->country('FR', 'FRA', 3017382, 'France', 66987244);
        for ($number = 0; $number <= DirectoryInterface::LIST_LIMIT; ++$number) {
            $places->city($france, 9000000 + $number, 'Ville ' . $number, 1000 + $number);
        }
        $this->loginMember();

        // Act
        $this->client->request('GET', '/en/geo/cities?country=FR');

        // Assert
        $names = array_column($this->cities(), 'name');
        self::assertCount(DirectoryInterface::LIST_LIMIT, $names);
        self::assertSame('Ville ' . DirectoryInterface::LIST_LIMIT, $names[0]);
        self::assertNotContains('Ville 0', $names);
        self::assertTrue($this->json()['cutOff']);
    }

    public function testWithoutAQueryAndACountryNothingIsListed(): void
    {
        // Arrange
        $this->loginMember();

        // Act
        $this->client->request('GET', '/en/geo/cities');

        // Assert
        self::assertSame([], $this->cities());
    }

    private function loginMember(): void
    {
        $this->client->loginUser(new Members(self::getContainer()->get(EntityManagerInterface::class))->member('Searcher'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function cities(): array
    {
        return $this->json()['cities'];
    }

    /**
     * @return array{cities: list<array<string, mixed>>, cutOff: bool}
     */
    private function json(): array
    {
        self::assertResponseIsSuccessful();

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
