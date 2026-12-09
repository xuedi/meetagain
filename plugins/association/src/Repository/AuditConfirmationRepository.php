<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\AuditConfirmation;
use Plugin\Association\Entity\Report;

/**
 * @extends ServiceEntityRepository<AuditConfirmation>
 */
class AuditConfirmationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuditConfirmation::class);
    }

    /**
     * @return list<AuditConfirmation>
     */
    public function findForReport(Report $report): array
    {
        return $this->findBy(['report' => $report], ['id' => 'ASC']);
    }
}
