<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\DonationRepository;

#[ORM\Entity(repositoryClass: DonationRepository::class)]
#[ORM\Table(name: 'plg_association_donation')]
class Donation
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Member $member;

    #[ORM\ManyToOne(targetEntity: Contact::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Contact $contact;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $receivedOn;

    #[ORM\Column(length: 16, enumType: DonationKind::class)]
    private DonationKind $kind;

    #[ORM\Column]
    private int $amount;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 16, nullable: true, enumType: DonationOrigin::class)]
    private ?DonationOrigin $origin = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $valuation = null;

    #[ORM\ManyToOne(targetEntity: BankEntry::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?BankEntry $entry = null;

    #[ORM\ManyToOne(targetEntity: Receipt::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Receipt $receipt = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(
        Organization $organization,
        ?Member $member,
        ?Contact $contact,
        DateTimeImmutable $receivedOn,
        DonationKind $kind,
        int $amount,
        DateTimeImmutable $createdAt,
    ) {
        $this->organization = $organization;
        $this->member = $member;
        $this->contact = $contact;
        $this->receivedOn = $receivedOn->setTime(0, 0);
        $this->kind = $kind;
        $this->amount = $amount;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getMember(): ?Member
    {
        return $this->member;
    }

    public function getContact(): ?Contact
    {
        return $this->contact;
    }

    public function donorName(): string
    {
        return $this->member?->getDisplayName() ?? $this->contact?->getName() ?? '';
    }

    public function getReceivedOn(): DateTimeImmutable
    {
        return $this->receivedOn;
    }

    public function getKind(): DonationKind
    {
        return $this->kind;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function getOrigin(): ?DonationOrigin
    {
        return $this->origin;
    }

    public function setOrigin(?DonationOrigin $origin): void
    {
        $this->origin = $origin;
    }

    public function getValuation(): ?string
    {
        return $this->valuation;
    }

    public function setValuation(?string $valuation): void
    {
        $this->valuation = $valuation;
    }

    public function getEntry(): ?BankEntry
    {
        return $this->entry;
    }

    public function setEntry(?BankEntry $entry): void
    {
        $this->entry = $entry;
    }

    public function getReceipt(): ?Receipt
    {
        return $this->receipt;
    }

    public function setReceipt(?Receipt $receipt): void
    {
        $this->receipt = $receipt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
