<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Entity\MembershipType;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\MembershipTypeRepository;
use Symfony\Component\Clock\ClockInterface;

readonly class MembershipTypeService
{
    public function __construct(
        private MembershipTypeRepository $types,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * @return list<MembershipType>
     */
    public function all(Organization $organization): array
    {
        return $this->types->findForOrganization($organization);
    }

    /**
     * @return list<MembershipType>
     */
    public function choosable(Organization $organization, ?MembershipType $current): array
    {
        $choosable = [];
        foreach ($this->all($organization) as $type) {
            if (!$type->isArchived() || $type === $current) {
                $choosable[] = $type;
            }
        }

        return $choosable;
    }

    /**
     * @return array<int, int>
     */
    public function memberCounts(Organization $organization): array
    {
        return $this->types->countMembersByType($organization);
    }

    public function find(Organization $organization, int $id): ?MembershipType
    {
        return $this->types->findOneOfOrganization($organization, $id);
    }

    public function draft(Organization $organization): MembershipType
    {
        return new MembershipType($organization, $this->clock->now());
    }

    public function isInUse(MembershipType $type): bool
    {
        return ($this->memberCounts($type->getOrganization())[(int) $type->getId()] ?? 0) > 0;
    }

    public function save(MembershipType $type): void
    {
        $this->entityManager->persist($type);
        $this->entityManager->flush();
    }

    public function delete(MembershipType $type): bool
    {
        if ($this->isInUse($type)) {
            return false;
        }

        $this->entityManager->remove($type);
        $this->entityManager->flush();

        return true;
    }
}
