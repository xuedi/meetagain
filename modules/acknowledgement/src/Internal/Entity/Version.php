<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Entity;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Module\Acknowledgement\Contract\BlockContent;
use Module\Acknowledgement\Contract\LocaleContent;
use Module\Acknowledgement\Contract\PageContent;
use Module\Acknowledgement\Internal\Repository\VersionRepository;
use SortDirection;

#[ORM\Entity(repositoryClass: VersionRepository::class)]
#[ORM\Table(name: 'mod_acknowledgement_version')]
#[ORM\UniqueConstraint(name: 'uniq_acknowledgement_version_number', columns: ['page_id', 'number'])]
class Version
{
    private const string FALLBACK_LOCALE = 'en';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * @var Collection<int, Block>
     */
    #[ORM\OneToMany(targetEntity: Block::class, mappedBy: 'version', cascade: ['persist'])]
    #[ORM\OrderBy(['locale' => SortDirection::Ascending, 'position' => SortDirection::Ascending])]
    private Collection $blocks;

    /**
     * @param array<string, string> $titles
     * @param array<string, string> $localeChecksums
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Page $page,
        #[ORM\Column]
        private int $number,
        #[ORM\Column(length: 64)]
        private string $checksum,
        #[ORM\Column]
        private array $titles,
        #[ORM\Column]
        private array $localeChecksums,
        #[ORM\Column]
        private bool $consentRequired,
        #[ORM\Column]
        private bool $showDiff,
        #[ORM\Column]
        private DateTimeImmutable $approvedAt,
        #[ORM\Column]
        private int $approvedByUserId,
        #[ORM\Column(options: ['default' => false])]
        private bool $mandatory = false,
    ) {
        $this->blocks = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPage(): Page
    {
        return $this->page;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function getLocaleChecksum(string $locale): ?string
    {
        return $this->localeChecksums[$locale] ?? null;
    }

    public function isConsentRequired(): bool
    {
        return $this->consentRequired;
    }

    public function isMandatory(): bool
    {
        return $this->mandatory;
    }

    public function isShowDiff(): bool
    {
        return $this->showDiff;
    }

    public function getApprovedAt(): DateTimeImmutable
    {
        return $this->approvedAt;
    }

    public function getApprovedByUserId(): int
    {
        return $this->approvedByUserId;
    }

    public function addBlock(Block $block): void
    {
        $this->blocks->add($block);
    }

    public function localeFor(string $locale): string
    {
        foreach ([$locale, self::FALLBACK_LOCALE] as $candidate) {
            if (isset($this->localeChecksums[$candidate])) {
                return $candidate;
            }
        }

        return array_key_first($this->localeChecksums) ?? $locale;
    }

    public function getTitle(string $locale): string
    {
        return $this->titles[$this->localeFor($locale)] ?? '';
    }

    public function getContent(): PageContent
    {
        $blocks = [];
        foreach ($this->blocks as $block) {
            $blocks[$block->getLocale()][] = new BlockContent($block->getType(), $block->getPayload(), $block->getPlainText());
        }

        $locales = [];
        foreach (array_keys($this->localeChecksums) as $locale) {
            $locales[$locale] = new LocaleContent($this->titles[$locale] ?? '', $blocks[$locale] ?? []);
        }

        return new PageContent($locales);
    }
}
