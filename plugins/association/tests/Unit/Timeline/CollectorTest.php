<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Timeline;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Timeline\Collector;
use Plugin\Association\Timeline\Entry;
use Plugin\Association\Timeline\SourceInterface;
use Symfony\Component\Translation\TranslatableMessage;

class CollectorTest extends TestCase
{
    public function testEntriesOfEverySourceAreMergedNewestFirst(): void
    {
        // Arrange
        $collector = new Collector([
            $this->source(['2026-03-01', '2026-11-01']),
            $this->source(['2026-06-15']),
        ]);

        // Act
        $entries = $collector->collect($this->organization(), new DateTimeImmutable('2026-11-30 10:00'));

        // Assert
        static::assertSame(['2026-11-01', '2026-06-15', '2026-03-01'], $this->dates($entries));
    }

    public function testEntriesOutsideTheLookbackOrInTheFutureAreDropped(): void
    {
        // Arrange
        $today = new DateTimeImmutable('2026-11-30');
        $oldest = $today->modify(sprintf('-%d months', Collector::LOOKBACK_MONTHS));
        $collector = new Collector([$this->source([
            $oldest->modify('-1 day')->format('Y-m-d'),
            $oldest->format('Y-m-d'),
            '2026-11-30',
            '2026-12-01',
        ])]);

        // Act
        $entries = $collector->collect($this->organization(), $today);

        // Assert
        static::assertSame(['2026-11-30', $oldest->format('Y-m-d')], $this->dates($entries));
    }

    public function testTheTimelineStopsAtItsLimit(): void
    {
        // Arrange
        $dates = [];
        for ($day = 0; $day < (Collector::LIMIT + 5); ++$day) {
            $dates[] = new DateTimeImmutable('2026-11-30')
                ->modify(sprintf('-%d days', $day))
                ->format('Y-m-d');
        }
        $collector = new Collector([$this->source($dates)]);

        // Act
        $entries = $collector->collect($this->organization(), new DateTimeImmutable('2026-11-30'));

        // Assert
        static::assertCount(Collector::LIMIT, $entries);
        static::assertSame('2026-11-30', $entries[0]->date->format('Y-m-d'));
    }

    /**
     * @param list<string> $dates
     */
    private function source(array $dates): SourceInterface
    {
        $source = $this->createStub(SourceInterface::class);
        $source
            ->method('entries')
            ->willReturn(array_map(
                static fn(string $date): Entry => new Entry(new DateTimeImmutable($date), 'scroll', new TranslatableMessage('key')),
                $dates,
            ));

        return $source;
    }

    /**
     * @param list<Entry> $entries
     * @return list<string>
     */
    private function dates(array $entries): array
    {
        return array_map(static fn(Entry $entry): string => $entry->date->format('Y-m-d'), $entries);
    }

    private function organization(): Organization
    {
        return new Organization('7', new DateTimeImmutable('2020-01-01'));
    }
}
