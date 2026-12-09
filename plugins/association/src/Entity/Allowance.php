<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\AllowanceRepository;

#[ORM\Entity(repositoryClass: AllowanceRepository::class)]
#[ORM\Table(name: 'plg_association_allowance')]
class Allowance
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

    #[ORM\Column(length: 32)]
    private string $kind;

    #[ORM\Column(length: 191)]
    private string $activity;

    #[ORM\Column]
    private int $amount;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $paidOn;

    #[ORM\ManyToOne(targetEntity: Booking::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Booking $booking = null;

    #[ORM\Column(length: 191)]
    private string $createdBy;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(
        Organization $organization,
        ?Member $member,
        ?Contact $contact,
        string $kind,
        string $activity,
        int $amount,
        DateTimeImmutable $paidOn,
        string $createdBy,
        DateTimeImmutable $createdAt,
    ) {
        $this->organization = $organization;
        $this->member = $member;
        $this->contact = $contact;
        $this->kind = $kind;
        $this->activity = mb_substr($activity, 0, 191);
        $this->amount = $amount;
        $this->paidOn = $paidOn->setTime(0, 0);
        $this->createdBy = $createdBy;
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

    public function getRecipientName(): string
    {
        return $this->member?->getDisplayName() ?? $this->contact?->getName() ?? '';
    }

    public function getRecipientKey(): string
    {
        return $this->member !== null ? 'm' . $this->member->getId() : 'c' . $this->contact?->getId();
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getActivity(): string
    {
        return $this->activity;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getPaidOn(): DateTimeImmutable
    {
        return $this->paidOn;
    }

    public function getBooking(): ?Booking
    {
        return $this->booking;
    }

    public function setBooking(?Booking $booking): void
    {
        $this->booking = $booking;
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
