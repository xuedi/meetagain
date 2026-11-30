<?php declare(strict_types=1);

namespace Plugin\Association\Timeline\Source;

use DateTimeImmutable;
use Override;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\BulletinRepository;
use Plugin\Association\Timeline\Entry;
use Plugin\Association\Timeline\SourceInterface;
use Symfony\Component\Translation\TranslatableMessage;

final readonly class BulletinSource implements SourceInterface
{
    public function __construct(
        private BulletinRepository $bulletins,
    ) {}

    #[Override]
    public function entries(Organization $organization, DateTimeImmutable $since, DateTimeImmutable $today): array
    {
        $entries = [];
        foreach ($this->bulletins->findPublishedBetween($organization, $since, $today) as $bulletin) {
            $entries[] = new Entry(
                $bulletin->getPublishedOn(),
                $bulletin->isMeetingReport() ? 'people-group' : 'bullhorn',
                new TranslatableMessage('association_membership.timeline_bulletin', ['%title%' => $bulletin->getTitle()]),
                $bulletin,
            );
        }

        return $entries;
    }
}
