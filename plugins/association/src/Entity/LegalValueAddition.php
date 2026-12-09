<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\LegalValueAdditionRepository;

#[ORM\Entity(repositoryClass: LegalValueAdditionRepository::class)]
#[ORM\Table(name: 'plg_association_legal_value')]
#[ORM\UniqueConstraint(name: 'uniq_association_legal_value', columns: ['jurisdiction', 'legal_key', 'valid_from'])]
class LegalValueAddition
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 8)]
    private string $jurisdiction;

    #[ORM\Column(length: 64)]
    private string $legalKey;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $validFrom;

    #[ORM\Column]
    private int $value;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $note;

    #[ORM\Column(length: 191)]
    private string $createdBy;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(
        string $jurisdiction,
        string $legalKey,
        DateTimeImmutable $validFrom,
        int $value,
        ?string $note,
        string $createdBy,
        DateTimeImmutable $createdAt,
    ) {
        $this->jurisdiction = $jurisdiction;
        $this->legalKey = $legalKey;
        $this->validFrom = $validFrom->setTime(0, 0);
        $this->value = $value;
        $this->note = $note === null ? null : mb_substr($note, 0, 191);
        $this->createdBy = $createdBy;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getJurisdiction(): string
    {
        return $this->jurisdiction;
    }

    public function getLegalKey(): string
    {
        return $this->legalKey;
    }

    public function getValidFrom(): DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function getValue(): int
    {
        return $this->value;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getCreatedBy(): string
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
