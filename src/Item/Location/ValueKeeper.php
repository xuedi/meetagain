<?php declare(strict_types=1);

namespace App\Item\Location;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

readonly class ValueKeeper
{
    /**
     * @param iterable<ValueKeeperInterface> $keepers
     */
    public function __construct(
        #[AutowireIterator(ValueKeeperInterface::class)]
        private iterable $keepers,
    ) {}

    public function find(int $locationId): ?ValueKeeperInterface
    {
        foreach ($this->keepers as $keeper) {
            if ($keeper->getNotice($locationId) !== null) {
                return $keeper;
            }
        }

        return null;
    }
}
