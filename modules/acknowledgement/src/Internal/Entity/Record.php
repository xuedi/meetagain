<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Module\Acknowledgement\Contract\Outcome;
use Module\Acknowledgement\Internal\Repository\RecordRepository;

#[ORM\Entity(repositoryClass: RecordRepository::class)]
#[ORM\Table(name: 'mod_acknowledgement_record')]
#[ORM\UniqueConstraint(name: 'uniq_acknowledgement_record_member', columns: ['version_id', 'user_id'])]
#[ORM\Index(name: 'idx_acknowledgement_record_user', columns: ['user_id'])]
class Record
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Version $version,
        #[ORM\Column]
        private int $userId,
        #[ORM\Column(length: 16, enumType: Outcome::class)]
        private Outcome $outcome,
        #[ORM\Column(length: 2)]
        private string $locale,
        #[ORM\Column(length: 64)]
        private string $localeChecksum,
        #[ORM\Column]
        private DateTimeImmutable $recordedAt,
    ) {}

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVersion(): Version
    {
        return $this->version;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    public function getOutcome(): Outcome
    {
        return $this->outcome;
    }

    public function revise(Outcome $outcome, string $locale, string $localeChecksum, DateTimeImmutable $now): void
    {
        $this->outcome = $outcome;
        $this->locale = $locale;
        $this->localeChecksum = $localeChecksum;
        $this->recordedAt = $now;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getLocaleChecksum(): string
    {
        return $this->localeChecksum;
    }

    public function getRecordedAt(): DateTimeImmutable
    {
        return $this->recordedAt;
    }
}
