<?php declare(strict_types=1);

namespace Plugin\Association\Timeline;

use DateTimeImmutable;
use Plugin\Association\Entity\Organization;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Contributes entries dated between `$since` and `$today` to the members' timeline. Every source is unioned.
 */
#[AutoconfigureTag]
interface SourceInterface
{
    /**
     * @return list<Entry>
     */
    public function entries(Organization $organization, DateTimeImmutable $since, DateTimeImmutable $today): array;
}
