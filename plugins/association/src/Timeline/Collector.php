<?php declare(strict_types=1);

namespace Plugin\Association\Timeline;

use DateTimeImmutable;
use Plugin\Association\Entity\Organization;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

readonly class Collector
{
    public const int LOOKBACK_MONTHS = 24;
    public const int LIMIT = 30;

    /**
     * @param iterable<SourceInterface> $sources
     */
    public function __construct(
        #[AutowireIterator(SourceInterface::class)]
        private iterable $sources,
    ) {}

    /**
     * @return list<Entry>
     */
    public function collect(Organization $organization, DateTimeImmutable $today): array
    {
        $today = $today->setTime(0, 0);
        $since = $today->modify(sprintf('-%d months', self::LOOKBACK_MONTHS));
        $from = $since->format('Y-m-d');
        $until = $today->format('Y-m-d');

        $entries = [];
        foreach ($this->sources as $source) {
            foreach ($source->entries($organization, $since, $today) as $entry) {
                $day = $entry->date->format('Y-m-d');
                if ($day >= $from && $day <= $until) {
                    $entries[] = $entry;
                }
            }
        }
        usort($entries, static fn(Entry $a, Entry $b): int => $b->date->format('Y-m-d') <=> $a->date->format('Y-m-d'));

        return array_slice($entries, 0, self::LIMIT);
    }
}
