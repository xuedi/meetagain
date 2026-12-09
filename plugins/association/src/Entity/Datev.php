<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
class Datev
{
    #[ORM\Column(name: 'datev_consultant', nullable: true)]
    private ?int $consultant = null;

    #[ORM\Column(name: 'datev_client', nullable: true)]
    private ?int $client = null;

    #[ORM\Column(name: 'datev_account_length', type: Types::SMALLINT, options: ['default' => 4])]
    private int $accountLength = 4;

    public function getConsultant(): ?int
    {
        return $this->consultant;
    }

    public function setConsultant(?int $consultant): void
    {
        $this->consultant = $consultant;
    }

    public function getClient(): ?int
    {
        return $this->client;
    }

    public function setClient(?int $client): void
    {
        $this->client = $client;
    }

    public function getAccountLength(): int
    {
        return $this->accountLength;
    }

    public function setAccountLength(int $accountLength): void
    {
        $this->accountLength = $accountLength;
    }
}
