<?php declare(strict_types=1);

namespace App\Entity;

use App\Entity\BlockType\Text as TextType;
use App\Enum\CmsBlock\CmsBlockType;
use App\Enum\MenuLocation;
use App\Validator\Constraints\ReservedSlug;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;

#[ORM\Entity]
#[ReservedSlug]
class Cms
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $slug = null;

    #[ORM\Column]
    private ?DateTimeImmutable $createdAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $createdBy = null;

    #[ORM\Column]
    private ?bool $published = null;

    #[ORM\Column]
    private ?bool $locked = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $emailFooter = false;

    /**
     * @var Collection<int, CmsMenuLocation>
     */
    #[ORM\OneToMany(targetEntity: CmsMenuLocation::class, mappedBy: 'cms', cascade: ['persist'], orphanRemoval: true)]
    private Collection $menuLocations;

    /**
     * @var Collection<int, CmsTitle>
     */
    #[ORM\OneToMany(targetEntity: CmsTitle::class, mappedBy: 'cms', cascade: ['persist'], orphanRemoval: true)]
    private Collection $titles;

    /**
     * @var Collection<int, CmsLinkName>
     */
    #[ORM\OneToMany(targetEntity: CmsLinkName::class, mappedBy: 'cms', cascade: ['persist'], orphanRemoval: true)]
    private Collection $linkNames;

    /**
     * @var Collection<int, CmsBlock>
     */
    #[ORM\OneToMany(targetEntity: CmsBlock::class, mappedBy: 'page', orphanRemoval: true)]
    #[ORM\OrderBy(['priority' => SortDirection::Ascending])]
    private Collection $blocks;

    public function __construct()
    {
        $this->menuLocations = new ArrayCollection();
        $this->titles = new ArrayCollection();
        $this->linkNames = new ArrayCollection();
        $this->blocks = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(?string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): static
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    public function isPublished(): ?bool
    {
        return $this->published;
    }

    public function setPublished(bool $published): static
    {
        $this->published = $published;

        return $this;
    }

    public function isLocked(): ?bool
    {
        return $this->locked;
    }

    public function setLocked(bool $locked): static
    {
        $this->locked = $locked;

        return $this;
    }

    public function isEmailFooter(): bool
    {
        return $this->emailFooter;
    }

    public function setEmailFooter(bool $emailFooter): static
    {
        $this->emailFooter = $emailFooter;

        return $this;
    }

    /**
     * @return Collection<int, CmsMenuLocation>
     */
    public function getMenuLocations(): Collection
    {
        return $this->menuLocations;
    }

    public function addMenuLocation(CmsMenuLocation $menuLocation): static
    {
        if (!$this->menuLocations->contains($menuLocation)) {
            $this->menuLocations->add($menuLocation);
            $menuLocation->setCms($this);
        }

        return $this;
    }

    public function removeMenuLocation(CmsMenuLocation $menuLocation): static
    {
        if ($this->menuLocations->removeElement($menuLocation) && $menuLocation->getCms() === $this) {
            $menuLocation->setCms(null);
        }

        return $this;
    }

    /**
     * @return Collection<int, CmsTitle>
     */
    public function getTitles(): Collection
    {
        return $this->titles;
    }

    public function addTitle(CmsTitle $title): static
    {
        if (!$this->titles->contains($title)) {
            $this->titles->add($title);
            $title->setCms($this);
        }

        return $this;
    }

    public function removeTitle(CmsTitle $title): static
    {
        if ($this->titles->removeElement($title) && $title->getCms() === $this) {
            $title->setCms(null);
        }

        return $this;
    }

    /**
     * @return Collection<int, CmsLinkName>
     */
    public function getLinkNames(): Collection
    {
        return $this->linkNames;
    }

    public function addLinkName(CmsLinkName $linkName): static
    {
        if (!$this->linkNames->contains($linkName)) {
            $this->linkNames->add($linkName);
            $linkName->setCms($this);
        }

        return $this;
    }

    public function removeLinkName(CmsLinkName $linkName): static
    {
        if ($this->linkNames->removeElement($linkName) && $linkName->getCms() === $this) {
            $linkName->setCms(null);
        }

        return $this;
    }

    /**
     * @return Collection<int, CmsBlock>
     */
    public function getBlocks(): Collection
    {
        return $this->blocks;
    }

    public function getLanguages(): array
    {
        $languages = $this->blocks->map(static fn(CmsBlock $b) => $b->getLanguage())->toArray();

        return array_values(array_unique($languages));
    }

    public function getLanguageFilteredBlockJsonList(string $language): Collection
    {
        return new ArrayCollection(
            $this->blocks
                ->filter(static fn(CmsBlock $b) => $b->getLanguage() === $language)
                ->map(static fn(CmsBlock $b) => $b->getBlockObject())
                ->toArray(),
        );
    }

    public function getPageTitle(string $language): ?string
    {
        return $this->titles->findFirst(static fn(int $k, CmsTitle $t) => $t->getLanguage() === $language)?->getTitle();
    }

    public function setPageTitle(string $language, ?string $title): static
    {
        $existing = $this->titles->findFirst(static fn(int $k, CmsTitle $t) => $t->getLanguage() === $language);
        if ($title === null || $title === '') {
            if ($existing !== null) {
                $this->removeTitle($existing);
            }

            return $this;
        }

        if ($existing === null) {
            $existing = new CmsTitle();
            $existing->setLanguage($language);
            $this->addTitle($existing);
        }
        $existing->setTitle($title);

        return $this;
    }

    public function getLinkName(string $language): ?string
    {
        return $this->linkNames->findFirst(static fn(int $k, CmsLinkName $l) => $l->getLanguage() === $language)?->getName();
    }

    public function setLinkName(string $language, ?string $name): static
    {
        $existing = $this->linkNames->findFirst(static fn(int $k, CmsLinkName $l) => $l->getLanguage() === $language);
        if ($name === null || $name === '') {
            if ($existing !== null) {
                $this->removeLinkName($existing);
            }

            return $this;
        }

        if ($existing === null) {
            $existing = new CmsLinkName();
            $existing->setLanguage($language);
            $this->addLinkName($existing);
        }
        $existing->setName($name);

        return $this;
    }

    /**
     * @param list<MenuLocation> $locations
     */
    public function setMenuLocations(array $locations): static
    {
        $kept = [];
        foreach ($this->menuLocations->toArray() as $menuLocation) {
            $location = $menuLocation->getLocation();
            if ($location === null || !in_array($location, $locations, true)) {
                $this->removeMenuLocation($menuLocation);
                continue;
            }

            $kept[] = $location;
        }

        foreach ($locations as $location) {
            if (in_array($location, $kept, true)) {
                continue;
            }

            $menuLocation = new CmsMenuLocation();
            $menuLocation->setLocation($location);
            $this->addMenuLocation($menuLocation);
            $kept[] = $location;
        }

        return $this;
    }

    public function getPageContent(string $language): ?string
    {
        $content = $this->blocks
            ->filter(static fn(CmsBlock $b) => $b->getLanguage() === $language && $b->getType() === CmsBlockType::Text)
            ->map(static fn(CmsBlock $b) => TextType::fromJson($b->getJson())->content)
            ->toArray();

        return $content !== [] ? implode("\n\n", $content) : null;
    }

    public function addBlock(CmsBlock $block): static
    {
        if (!$this->blocks->contains($block)) {
            $this->blocks->add($block);
            $block->setPage($this);
        }

        return $this;
    }

    public function removeBlock(CmsBlock $block): static
    {
        if ($this->blocks->removeElement($block) && $block->getPage() === $this) {
            $block->setPage(null);
        }

        return $this;
    }
}
