<?php declare(strict_types=1);

namespace Plugin\Association\Timeline\Source;

use DateTimeImmutable;
use Override;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\TermRepository;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Timeline\Entry;
use Plugin\Association\Timeline\SourceInterface;
use Symfony\Component\Translation\TranslatableMessage;

final readonly class TermSource implements SourceInterface
{
    public function __construct(
        private TermRepository $terms,
        private OfficeService $offices,
    ) {}

    #[Override]
    public function entries(Organization $organization, DateTimeImmutable $since, DateTimeImmutable $today): array
    {
        $entries = [];
        foreach ($this->terms->findForOrganization($organization) as $term) {
            $parameters = [
                '%name%' => $this->nameOf($term->getMember()),
                '%office%' => $term->getOffice()->getName(),
            ];
            $entries[] = new Entry($term->getStartsOn(), 'user-tie', new TranslatableMessage('association_membership.timeline_term_started', $parameters));

            $lastDay = $this->offices->lastDayOf($term);
            if ($lastDay !== null && $lastDay <= $today) {
                $entries[] = new Entry($lastDay, 'user-tie', new TranslatableMessage('association_membership.timeline_term_ended', $parameters));
            }
        }

        return $entries;
    }

    private function nameOf(Member $member): string|TranslatableMessage
    {
        return (
            $member->isPseudonymised()
                ? new TranslatableMessage('association_membership.former_member', ['%number%' => $member->getMemberNumber()])
                : $member->getDisplayName()
        );
    }
}
