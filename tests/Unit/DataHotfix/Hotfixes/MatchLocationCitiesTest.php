<?php declare(strict_types=1);

namespace Tests\Unit\DataHotfix\Hotfixes;

use App\DataHotfix\DeferredException;
use App\DataHotfix\Hotfixes\MatchLocationCities;
use Doctrine\DBAL\Connection;
use Module\Geo\Contract\CityView;
use Module\Geo\Contract\DirectoryInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

final class MatchLocationCitiesTest extends TestCase
{
    /** @var array<int, int> */
    private array $written = [];

    public function testTheTextAndThePositionDecideAndTheRestIsLogged(): void
    {
        // Arrange
        $logger = new class extends AbstractLogger {
            /** @var list<array<array-key, mixed>> */
            public array $contexts = [];

            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->contexts[] = $context;
            }
        };
        $rows = [
            ['id' => 1, 'city' => ' Berlin ', 'latitude' => null, 'longitude' => null],
            ['id' => 2, 'city' => 'Springfield', 'latitude' => '39.8', 'longitude' => '-89.6'],
            ['id' => 3, 'city' => 'Springfield', 'latitude' => null, 'longitude' => ''],
        ];
        $hotfix = new MatchLocationCities($this->connection($rows), $this->directory(), $logger);

        // Act
        $hotfix->execute();

        // Assert
        self::assertSame([1 => 7, 2 => 8], $this->written);
        self::assertSame([['location_id' => 3, 'city' => 'Springfield'], ['matched' => 2, 'unmatched' => 1]], $logger->contexts);
    }

    public function testItWaitsForTheDirectory(): void
    {
        // Arrange
        $hotfix = new MatchLocationCities($this->connection([]), $this->directory(false), $this->createStub(AbstractLogger::class));

        // Assert
        $this->expectException(DeferredException::class);

        // Act
        $hotfix->execute();
    }

    public function testWithoutTheColumnThereIsNothingToDo(): void
    {
        // Arrange
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturn(0);
        $connection->expects(self::never())->method('fetchAllAssociative');

        // Act
        new MatchLocationCities($connection, $this->directory(false), $this->createStub(AbstractLogger::class))->execute();
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function connection(array $rows): Connection
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn(1);
        $connection->method('fetchAllAssociative')->willReturn($rows);
        $connection
            ->method('update')
            ->willReturnCallback(function (string $table, array $data, array $criteria): int {
                $this->written[$criteria['id']] = $data['city_id'];

                return 1;
            });

        return $connection;
    }

    private function directory(bool $hasCities = true): DirectoryInterface
    {
        $city = static fn(int $id, string $name): CityView => new CityView($id, $id, 'city', 'DE', $name, 'Germany', 0.0, 0.0, 'Europe/Berlin', 1);
        $directory = $this->createStub(DirectoryInterface::class);
        $directory->method('hasCities')->willReturn($hasCities);
        $directory
            ->method('findCityNamed')
            ->willReturnCallback(static fn(string $name, ?float $latitude): ?CityView => match (true) {
                $name === 'Berlin' => $city(7, $name),
                $latitude !== null => $city(8, $name),
                default => null,
            });

        return $directory;
    }
}
