<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Module\Acknowledgement\Internal\Repository\PageRepository;

#[ORM\Entity(repositoryClass: PageRepository::class)]
#[ORM\Table(name: 'mod_acknowledgement_page')]
#[ORM\UniqueConstraint(name: 'uniq_acknowledgement_page_cms', columns: ['cms_id'])]
class Page
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $editedAt = null;

    public function __construct(
        #[ORM\Column]
        private int $cmsId,
        #[ORM\Column]
        private int $addedByUserId,
        #[ORM\Column]
        private DateTimeImmutable $addedAt,
    ) {}

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCmsId(): int
    {
        return $this->cmsId;
    }

    public function getAddedByUserId(): int
    {
        return $this->addedByUserId;
    }

    public function getAddedAt(): DateTimeImmutable
    {
        return $this->addedAt;
    }

    public function getEditedAt(): ?DateTimeImmutable
    {
        return $this->editedAt;
    }
}
