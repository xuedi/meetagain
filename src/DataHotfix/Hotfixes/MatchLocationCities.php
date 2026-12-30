<?php declare(strict_types=1);

namespace App\DataHotfix\Hotfixes;

use App\DataHotfix\DataHotfixInterface;
use App\DataHotfix\DeferredException;
use Doctrine\DBAL\Connection;
use Module\Geo\Contract\DirectoryInterface;
use Override;
use Psr\Log\LoggerInterface;

readonly class MatchLocationCities implements DataHotfixInterface
{
    private const string READER_LOCALE = 'en';

    public function __construct(
        private Connection $connection,
        private DirectoryInterface $directory,
        private LoggerInterface $logger,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return '2026_12_30_match_location_cities';
    }

    #[Override]
    public function execute(): void
    {
        $columns = "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'location' AND column_name = 'city'";
        if ((int) $this->connection->fetchOne($columns) === 0) {
            return;
        }
        if (!$this->directory->hasCities()) {
            throw new DeferredException('Deferring until the geo directory holds cities.');
        }

        $matched = 0;
        $rows = $this->connection->fetchAllAssociative(
            "SELECT id, city, latitude, longitude FROM location WHERE city_id IS NULL AND TRIM(city) != '' ORDER BY id",
        );
        foreach ($rows as $row) {
            $city = $this->directory->findCityNamed(
                trim((string) $row['city']),
                is_numeric($row['latitude']) ? (float) $row['latitude'] : null,
                is_numeric($row['longitude']) ? (float) $row['longitude'] : null,
                self::READER_LOCALE,
            );
            if ($city === null) {
                $this->logger->info('Location city not matched', ['location_id' => $row['id'], 'city' => $row['city']]);
                continue;
            }

            $this->connection->update('location', ['city_id' => $city->id], ['id' => $row['id']]);
            ++$matched;
        }

        $this->logger->info('Matched location cities', ['matched' => $matched, 'unmatched' => count($rows) - $matched]);
    }
}
