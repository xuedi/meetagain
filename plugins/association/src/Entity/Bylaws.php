<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Repository\BylawsRepository;

#[ORM\Entity(repositoryClass: BylawsRepository::class)]
#[ORM\Table(name: 'plg_association_bylaws')]
class Bylaws
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column(length: 191)]
    private string $label = '';

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $adoptedOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $inForceOn = null;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $parameters;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Organization $organization, Parameters $parameters, DateTimeImmutable $now)
    {
        $this->organization = $organization;
        $this->parameters = $parameters->toArray();
        $this->adoptedOn = $now->setTime(0, 0);
        $this->createdAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): void
    {
        $this->label = $label;
    }

    public function getAdoptedOn(): DateTimeImmutable
    {
        return $this->adoptedOn;
    }

    public function setAdoptedOn(DateTimeImmutable $adoptedOn): void
    {
        $this->adoptedOn = $adoptedOn;
    }

    public function getInForceOn(): ?DateTimeImmutable
    {
        return $this->inForceOn;
    }

    public function setInForceOn(?DateTimeImmutable $inForceOn): void
    {
        $this->inForceOn = $inForceOn;
    }

    /**
     * @return array<string, mixed>
     */
    public function getParameterData(): array
    {
        return $this->parameters;
    }

    public function setParameters(Parameters $parameters): void
    {
        $this->parameters = $parameters->toArray();
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
