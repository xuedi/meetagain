<?php declare(strict_types=1);

namespace Plugin\Association\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Plugin\Association\Entity\LegalValueAddition;

/**
 * @extends ServiceEntityRepository<LegalValueAddition>
 */
class LegalValueAdditionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LegalValueAddition::class);
    }

    /**
     * @return list<LegalValueAddition>
     */
    public function findForJurisdiction(string $jurisdiction): array
    {
        return $this->findBy(['jurisdiction' => $jurisdiction], ['legalKey' => 'ASC', 'validFrom' => 'ASC']);
    }
}
