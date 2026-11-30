<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Publisher\PluginSettings\Resolver;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\OrganizationRepository;
use Symfony\Component\Clock\ClockInterface;

readonly class OrganizationService
{
    public function __construct(
        private OrganizationRepository $organizations,
        private Resolver $resolver,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function current(): ?Organization
    {
        return $this->organizations->findForScope($this->resolver->resolveScopeId());
    }

    public function currentOrNew(): Organization
    {
        return $this->current() ?? new Organization($this->resolver->resolveScopeId(), $this->clock->now());
    }

    public function save(Organization $organization): void
    {
        $this->entityManager->persist($organization);
        $this->entityManager->flush();
    }
}
