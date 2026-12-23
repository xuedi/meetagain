<?php declare(strict_types=1);

namespace Tests\Unit\Metrics;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

class DashboardsTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../../';
    private const string FOLDER = self::ROOT . 'docker/metrics/grafana/dashboards/';
    private const array CORE_ROUTE_LABELS = ['_none', '_blocked', '_health'];
    private const string CLUSTER_PREFIX = 'container_';

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function dashboards(): iterable
    {
        foreach (self::load() as $file => $dashboard) {
            yield $file => [$dashboard];
        }
    }

    public function testEveryDashboardHasItsOwnUidAndTheOverviewKeepsIts(): void
    {
        // Arrange
        $dashboards = self::load();

        // Act
        $uids = array_column($dashboards, 'uid');

        // Assert
        static::assertSame($uids, array_values(array_unique($uids)));
        static::assertSame('meetagain-overview', $dashboards['meetagain.json']['uid']);
    }

    /** @param array<string, mixed> $dashboard */
    #[DataProvider('dashboards')]
    public function testADashboardIsLinkedAndReadsTheChosenDataSource(array $dashboard): void
    {
        // Assert
        static::assertContains('meetagain', $dashboard['tags']);
        static::assertSame(['meetagain'], $dashboard['links'][0]['tags']);
        foreach (self::charts($dashboard) as $panel) {
            static::assertSame('${datasource}', $panel['datasource']['uid'], $panel['title']);
            static::assertNotSame('', $panel['description'], $panel['title']);
        }
    }

    /** @param array<string, mixed> $dashboard */
    #[DataProvider('dashboards')]
    public function testNoChartDrawsALineAcrossMissingData(array $dashboard): void
    {
        // Assert
        foreach (self::charts($dashboard) as $panel) {
            static::assertNotTrue($panel['fieldConfig']['defaults']['custom']['spanNulls'] ?? false, $panel['title']);
        }
    }

    /** @param array<string, mixed> $dashboard */
    #[DataProvider('dashboards')]
    public function testEveryRequestQuerySaysWhichRoutesItMeans(array $dashboard): void
    {
        // Arrange
        $unspecific = [];

        // Act
        foreach (self::charts($dashboard) as $panel) {
            foreach (array_column($panel['targets'], 'expr') as $query) {
                preg_match_all('/http_request_\w+\{([^}]*)}/', $query, $matches);
                foreach ($matches[1] as $selector) {
                    if (preg_match('/\broute(=|!=|=~|!~)"/', $selector) !== 1) {
                        $unspecific[] = $panel['title'];
                    }
                }
            }
        }

        // Assert
        static::assertSame([], $unspecific);
    }

    /** @param array<string, mixed> $dashboard */
    #[DataProvider('dashboards')]
    public function testEveryVisibleFilterIsObeyedByEveryQuery(array $dashboard): void
    {
        // Arrange
        $filters = [];
        foreach ($dashboard['templating']['list'] as $variable) {
            if ($variable['type'] === 'query') {
                $filters[] = '$' . $variable['name'];
            }
        }

        // Assert
        static::assertContains('$app', $filters);
        foreach (self::charts($dashboard) as $panel) {
            foreach (array_column($panel['targets'], 'expr') as $query) {
                $isCollectedByTheCluster =
                    str_contains($query, 'container_memory_working_set_bytes') || str_contains($query, 'container_spec_memory_limit_bytes');
                foreach ($isCollectedByTheCluster ? ['$namespace'] : $filters as $filter) {
                    static::assertStringContainsString('"' . $filter . '"', $query, $panel['title']);
                }
            }
        }
    }

    public function testOnlyRouteLabelsTheCoreKnowsAreNamed(): void
    {
        // Arrange
        $sources = glob(self::FOLDER . '*.json') ?: [];
        foreach (Finder::create()
            ->files()
            ->in(self::ROOT . 'bin/tools/metrics/src')
            ->name('*.rs') as $file) {
            $sources[] = $file->getPathname();
        }
        $unknown = [];

        // Act
        foreach ($sources as $path) {
            preg_match_all('/(?:route(?:=~|!~|!=|=)\\\\*"|\|)(_[a-z_]+)|"(_[a-z_]+)" =>/', (string) file_get_contents($path), $matches);
            $named = array_filter([...$matches[1], ...$matches[2]]);
            foreach (array_diff($named, self::CORE_ROUTE_LABELS) as $label) {
                $unknown[] = basename($path) . ': ' . $label;
            }
        }

        // Assert
        static::assertGreaterThan(5, count($sources));
        static::assertSame([], $unknown);
    }

    /** @param array<string, mixed> $dashboard */
    #[DataProvider('dashboards')]
    public function testOnlyMeasurementsTheCoreSendsAreNamed(array $dashboard): void
    {
        // Arrange
        $measurements = self::measurements();
        $unknown = [];

        // Act
        foreach (self::charts($dashboard) as $panel) {
            foreach (array_column($panel['targets'], 'expr') as $query) {
                preg_match_all('/\b([a-z][a-z0-9]*(?:_[a-z0-9]+)+)\{/', $query, $matches);
                foreach ($matches[1] as $metric) {
                    $sentByCore = array_filter($measurements, static fn(string $measurement): bool => str_starts_with($metric, $measurement . '_'));
                    if ($sentByCore === [] && !str_starts_with($metric, self::CLUSTER_PREFIX)) {
                        $unknown[] = $panel['title'] . ': ' . $metric;
                    }
                }
            }
        }

        // Assert
        static::assertContains('http_request', $measurements);
        static::assertSame([], $unknown);
    }

    /** @return list<string> */
    private static function measurements(): array
    {
        $measurements = ['failure'];
        foreach (Finder::create()
            ->files()
            ->in([self::ROOT . 'src', self::ROOT . 'modules'])
            ->exclude('tests')
            ->name('*.php') as $file) {
            preg_match_all("/new Point\\(\\s*'([a-z_]+)'/", $file->getContents(), $matches);
            $measurements = [...$measurements, ...$matches[1]];
        }

        return array_values(array_unique($measurements));
    }

    /** @return array<string, array<string, mixed>> */
    private static function load(): array
    {
        $dashboards = [];
        foreach (glob(self::FOLDER . '*.json') ?: [] as $path) {
            $dashboards[basename($path)] = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        }

        return $dashboards;
    }

    /**
     * @param array<string, mixed> $dashboard
     * @return list<array<string, mixed>>
     */
    private static function charts(array $dashboard): array
    {
        return array_values(array_filter($dashboard['panels'], static fn(array $panel): bool => $panel['type'] !== 'row'));
    }
}
