<?php declare(strict_types=1);

namespace Plugin\Association\Timeline\Source;

use DateTimeImmutable;
use Override;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Timeline\Entry;
use Plugin\Association\Timeline\SourceInterface;
use Symfony\Component\Translation\TranslatableMessage;

final readonly class MemberSource implements SourceInterface
{
    public const array ANNIVERSARY_YEARS = [10, 25, 40, 50];

    public function __construct(
        private MemberRepository $members,
    ) {}

    #[Override]
    public function entries(Organization $organization, DateTimeImmutable $since, DateTimeImmutable $today): array
    {
        $entries = [];
        foreach ($this->members->findCurrent($organization, $today) as $member) {
            if (!$member->isListed() || $member->getExitOn() !== null) {
                continue;
            }

            $name = $member->getDisplayName();
            $entries[] = new Entry($member->getJoinedOn(), 'hand-holding-heart', new TranslatableMessage('association_membership.timeline_welcome', [
                '%name%' => $name,
            ]));
            foreach (self::ANNIVERSARY_YEARS as $years) {
                $entries[] = new Entry(
                    $member->getJoinedOn()->modify(sprintf('+%d years', $years)),
                    'award',
                    new TranslatableMessage('association_membership.timeline_anniversary', ['%name%' => $name, '%years%' => $years]),
                );
            }
        }

        return $entries;
    }
}
