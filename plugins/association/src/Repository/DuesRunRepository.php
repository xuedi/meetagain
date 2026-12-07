<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\DuesRun;
use Plugin\Association\Entity\DuesSchedule;
use Plugin\Association\Entity\Organization;

/**
 * @extends ServiceEntityRepository<DuesRun>
 */
class DuesRunRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DuesRun::class);
    }

    /**
     * @return list<DuesRun>
     */
    public function findForOrganization(Organization $organization): array
    {
        return $this->findBy(['organization' => $organization], ['periodStart' => 'DESC', 'id' => 'DESC']);
    }

    public function findOneOfOrganization(Organization $organization, int $id): ?DuesRun
    {
        return $this->findOneBy(['organization' => $organization, 'id' => $id]);
    }

    public function findOneForPeriod(DuesSchedule $schedule, DateTimeImmutable $periodStart): ?DuesRun
    {
        return $this->findOneBy(['schedule' => $schedule, 'periodStart' => $periodStart->setTime(0, 0)]);
    }

    public function countForSchedule(DuesSchedule $schedule): int
    {
        return $this->count(['schedule' => $schedule]);
    }
}
