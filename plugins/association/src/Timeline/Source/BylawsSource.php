<?php declare(strict_types=1);

namespace Plugin\Association\Timeline\Source;

use DateTimeImmutable;
use Override;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\BylawsRepository;
use Plugin\Association\Timeline\Entry;
use Plugin\Association\Timeline\SourceInterface;
use Symfony\Component\Translation\TranslatableMessage;

final readonly class BylawsSource implements SourceInterface
{
    public function __construct(
        private BylawsRepository $bylaws,
    ) {}

    #[Override]
    public function entries(Organization $organization, DateTimeImmutable $since, DateTimeImmutable $today): array
    {
        $entries = [];
        foreach ($this->bylaws->findForOrganization($organization) as $version) {
            $inForceOn = $version->getInForceOn();
            if ($inForceOn !== null) {
                $entries[] = new Entry($inForceOn, 'scroll', new TranslatableMessage('association_membership.timeline_bylaws_in_force', [
                    '%label%' => $version->getLabel(),
                ]));
            }
        }

        return $entries;
    }
}
