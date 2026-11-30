<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Entity\Bylaws;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Jurisdiction\Registry;
use Plugin\Association\Jurisdiction\RulebookInterface;
use Plugin\Association\Repository\BylawsRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;

readonly class BylawsService
{
    public function __construct(
        private BylawsRepository $bylaws,
        private Registry $rulebooks,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * @return list<Bylaws>
     */
    public function versions(Organization $organization): array
    {
        return $this->bylaws->findForOrganization($organization);
    }

    public function find(Organization $organization, int $id): ?Bylaws
    {
        return $this->bylaws->findOneOfOrganization($organization, $id);
    }

    public function inForceOn(Organization $organization, DateTimeImmutable $date): ?Bylaws
    {
        $day = $date->format('Y-m-d');
        $current = null;
        foreach ($this->versions($organization) as $version) {
            $inForce = $version->getInForceOn()?->format('Y-m-d');
            if ($inForce === null || $inForce > $day) {
                continue;
            }
            if ($current === null || $this->ranksAbove($version, $current)) {
                $current = $version;
            }
        }

        return $current;
    }

    public function parametersOf(Bylaws $bylaws): Parameters
    {
        return Parameters::fromArray($bylaws->getParameterData(), $this->rulebook($bylaws->getOrganization())->defaults());
    }

    public function parametersInForceOn(Organization $organization, DateTimeImmutable $date): Parameters
    {
        $version = $this->inForceOn($organization, $date);

        return $version === null ? $this->rulebook($organization)->defaults() : $this->parametersOf($version);
    }

    public function draft(Organization $organization): Bylaws
    {
        $now = $this->clock->now();

        return new Bylaws($organization, $this->parametersInForceOn($organization, $now), $now);
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function violations(Organization $organization, Parameters $parameters): array
    {
        return [...$parameters->violations(), ...$this->rulebook($organization)->violations($parameters)];
    }

    public function exitDate(Organization $organization, DateTimeImmutable $noticeReceivedOn): DateTimeImmutable
    {
        return $this->rulebook($organization)->exitDate($noticeReceivedOn, $this->parametersInForceOn($organization, $noticeReceivedOn));
    }

    public function rulebook(Organization $organization): RulebookInterface
    {
        return $this->rulebooks->for($organization->getJurisdiction());
    }

    public function save(Bylaws $bylaws): void
    {
        $this->entityManager->persist($bylaws);
        $this->entityManager->flush();
    }

    private function ranksAbove(Bylaws $candidate, Bylaws $current): bool
    {
        $key = static fn(Bylaws $version): string => sprintf(
            '%s %s %010d',
            $version->getInForceOn()?->format('Y-m-d'),
            $version->getAdoptedOn()->format('Y-m-d'),
            (int) $version->getId(),
        );

        return $key($candidate) > $key($current);
    }
}
