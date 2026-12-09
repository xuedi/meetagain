<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
class Creditor
{
    #[ORM\Column(name: 'creditor_id', length: 35, nullable: true)]
    private ?string $identifier = null;

    #[ORM\Column(name: 'creditor_name', length: 70, nullable: true)]
    private ?string $name = null;

    #[ORM\Column(name: 'iban', length: 34, nullable: true)]
    private ?string $iban = null;

    #[ORM\Column(name: 'bic', length: 11, nullable: true)]
    private ?string $bic = null;

    public function getIdentifier(): ?string
    {
        return $this->identifier;
    }

    public function setIdentifier(?string $identifier): void
    {
        $this->identifier = $identifier;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): void
    {
        $this->name = $name;
    }

    public function getIban(): ?string
    {
        return $this->iban;
    }

    public function setIban(?string $iban): void
    {
        $this->iban = $iban;
    }

    public function getBic(): ?string
    {
        return $this->bic;
    }

    public function setBic(?string $bic): void
    {
        $this->bic = $bic;
    }

    public function isComplete(): bool
    {
        return $this->identifier !== null && $this->iban !== null;
    }
}
