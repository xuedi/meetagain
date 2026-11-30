<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\OrganizationRepository;

#[ORM\Entity(repositoryClass: OrganizationRepository::class)]
#[ORM\Table(name: 'plg_association_organization')]
#[ORM\UniqueConstraint(name: 'uniq_association_organization_scope', columns: ['scope_id'])]
class Organization
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $scopeId;

    #[ORM\Column(length: 191)]
    private string $name = '';

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $seat = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $registerCourt = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $registerNumber = null;

    #[ORM\Column(length: 8, options: ['default' => ''])]
    private string $jurisdiction = '';

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(?string $scopeId, DateTimeImmutable $createdAt)
    {
        $this->scopeId = $scopeId;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getScopeId(): ?string
    {
        return $this->scopeId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getSeat(): ?string
    {
        return $this->seat;
    }

    public function setSeat(?string $seat): void
    {
        $this->seat = $seat;
    }

    public function getRegisterCourt(): ?string
    {
        return $this->registerCourt;
    }

    public function setRegisterCourt(?string $registerCourt): void
    {
        $this->registerCourt = $registerCourt;
    }

    public function getRegisterNumber(): ?string
    {
        return $this->registerNumber;
    }

    public function setRegisterNumber(?string $registerNumber): void
    {
        $this->registerNumber = $registerNumber;
    }

    public function isRegistered(): bool
    {
        return $this->registerNumber !== null && $this->registerNumber !== '';
    }

    public function getJurisdiction(): string
    {
        return $this->jurisdiction;
    }

    public function setJurisdiction(string $jurisdiction): void
    {
        $this->jurisdiction = $jurisdiction;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
