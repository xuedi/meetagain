<?php declare(strict_types=1);

namespace Plugin\Association\Timeline\Source;

use DateTimeImmutable;
use Override;
use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\AssemblyRepository;
use Plugin\Association\Timeline\Entry;
use Plugin\Association\Timeline\SourceInterface;
use Symfony\Component\Translation\TranslatableMessage;

final readonly class AssemblySource implements SourceInterface
{
    public function __construct(
        private AssemblyRepository $assemblies,
    ) {}

    #[Override]
    public function entries(Organization $organization, DateTimeImmutable $since, DateTimeImmutable $today): array
    {
        $entries = [];
        foreach ($this->assemblies->findConvenedForOrganization($organization, Body::Members) as $assembly) {
            $convocation = $assembly->getConvocation();
            if ($convocation === null) {
                continue;
            }
            $parameters = ['%title%' => $assembly->getTitle()];
            $entries[] = new Entry(
                $convocation->getDispatchedAt(),
                'people-group',
                new TranslatableMessage('association_membership.timeline_assembly_convened', $parameters),
            );
            $cancelledAt = $assembly->getCancelledAt();
            if ($cancelledAt !== null) {
                $entries[] = new Entry($cancelledAt, 'ban', new TranslatableMessage('association_membership.timeline_assembly_cancelled', $parameters));
            }
        }

        return $entries;
    }
}
