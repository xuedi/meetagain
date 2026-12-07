<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\MemberRepository;

#[ORM\Entity(repositoryClass: MemberRepository::class)]
#[ORM\Table(name: 'plg_association_member')]
#[ORM\UniqueConstraint(name: 'uniq_association_member_number', columns: ['organization_id', 'member_number'])]
#[ORM\UniqueConstraint(name: 'uniq_association_member_user', columns: ['organization_id', 'user_id'])]
class Member
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\Column]
    private int $memberNumber;

    #[ORM\Column(length: 191)]
    private string $firstName = '';

    #[ORM\Column(length: 191)]
    private string $lastName = '';

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $street = null;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $postalCode = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $city = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $birthDate = null;

    #[ORM\ManyToOne(targetEntity: MembershipType::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?MembershipType $membershipType = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $joinedOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $noticeReceivedOn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $exitOn = null;

    #[ORM\Column(length: 16, nullable: true, enumType: ExitReason::class)]
    private ?ExitReason $exitReason = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Member $payer = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $user = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $listingConsentOn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $photoConsentOn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $publicationConsentOn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $privacyNoticeGivenOn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $pseudonymisedOn = null;

    #[ORM\ManyToOne(targetEntity: RegisterImport::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?RegisterImport $registerImport = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Organization $organization, int $memberNumber, DateTimeImmutable $now)
    {
        $this->organization = $organization;
        $this->memberNumber = $memberNumber;
        $this->joinedOn = $now->setTime(0, 0);
        $this->createdAt = $now;
    }

    public function isFormer(DateTimeImmutable $today): bool
    {
        return $this->exitOn !== null && $this->exitOn->format('Y-m-d') < $today->format('Y-m-d');
    }

    public function isLeaving(DateTimeImmutable $today): bool
    {
        return $this->exitOn !== null && !$this->isFormer($today);
    }

    public function getDisplayName(): string
    {
        return trim($this->firstName . ' ' . $this->lastName);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getMemberNumber(): int
    {
        return $this->memberNumber;
    }

    public function setMemberNumber(int $memberNumber): void
    {
        $this->memberNumber = $memberNumber;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): void
    {
        $this->firstName = $firstName;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): void
    {
        $this->lastName = $lastName;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): void
    {
        $this->email = $email;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): void
    {
        $this->phone = $phone;
    }

    public function getStreet(): ?string
    {
        return $this->street;
    }

    public function setStreet(?string $street): void
    {
        $this->street = $street;
    }

    public function getPostalCode(): ?string
    {
        return $this->postalCode;
    }

    public function setPostalCode(?string $postalCode): void
    {
        $this->postalCode = $postalCode;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(?string $city): void
    {
        $this->city = $city;
    }

    public function getEncryptedBirthDate(): ?string
    {
        return $this->birthDate;
    }

    public function setEncryptedBirthDate(?string $birthDate): void
    {
        $this->birthDate = $birthDate;
    }

    public function getMembershipType(): ?MembershipType
    {
        return $this->membershipType;
    }

    public function setMembershipType(?MembershipType $membershipType): void
    {
        $this->membershipType = $membershipType;
    }

    public function getJoinedOn(): DateTimeImmutable
    {
        return $this->joinedOn;
    }

    public function setJoinedOn(DateTimeImmutable $joinedOn): void
    {
        $this->joinedOn = $joinedOn;
    }

    public function getNoticeReceivedOn(): ?DateTimeImmutable
    {
        return $this->noticeReceivedOn;
    }

    public function getExitOn(): ?DateTimeImmutable
    {
        return $this->exitOn;
    }

    public function getExitReason(): ?ExitReason
    {
        return $this->exitReason;
    }

    public function recordNotice(DateTimeImmutable $receivedOn, DateTimeImmutable $exitOn): void
    {
        $this->noticeReceivedOn = $receivedOn->setTime(0, 0);
        $this->exitOn = $exitOn->setTime(0, 0);
        $this->exitReason = ExitReason::Notice;
    }

    public function withdrawNotice(): void
    {
        $this->noticeReceivedOn = null;
        $this->exitOn = null;
        $this->exitReason = null;
    }

    public function recordExit(DateTimeImmutable $exitOn, ExitReason $reason): void
    {
        $this->noticeReceivedOn = null;
        $this->exitOn = $exitOn->setTime(0, 0);
        $this->exitReason = $reason;
    }

    public function getPayer(): ?Member
    {
        return $this->payer;
    }

    public function setPayer(?Member $payer): void
    {
        $this->payer = $payer;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): void
    {
        $this->user = $user;
    }

    public function getListingConsentOn(): ?DateTimeImmutable
    {
        return $this->listingConsentOn;
    }

    public function setListingConsentOn(?DateTimeImmutable $listingConsentOn): void
    {
        $this->listingConsentOn = $listingConsentOn?->setTime(0, 0);
    }

    public function isListed(): bool
    {
        return $this->listingConsentOn !== null;
    }

    public function getPhotoConsentOn(): ?DateTimeImmutable
    {
        return $this->photoConsentOn;
    }

    public function setPhotoConsentOn(?DateTimeImmutable $photoConsentOn): void
    {
        $this->photoConsentOn = $photoConsentOn?->setTime(0, 0);
    }

    public function getPublicationConsentOn(): ?DateTimeImmutable
    {
        return $this->publicationConsentOn;
    }

    public function setPublicationConsentOn(?DateTimeImmutable $publicationConsentOn): void
    {
        $this->publicationConsentOn = $publicationConsentOn?->setTime(0, 0);
    }

    public function getPrivacyNoticeGivenOn(): ?DateTimeImmutable
    {
        return $this->privacyNoticeGivenOn;
    }

    public function setPrivacyNoticeGivenOn(?DateTimeImmutable $privacyNoticeGivenOn): void
    {
        $this->privacyNoticeGivenOn = $privacyNoticeGivenOn?->setTime(0, 0);
    }

    public function getPseudonymisedOn(): ?DateTimeImmutable
    {
        return $this->pseudonymisedOn;
    }

    public function isPseudonymised(): bool
    {
        return $this->pseudonymisedOn !== null;
    }

    public function pseudonymise(DateTimeImmutable $today): void
    {
        $this->firstName = '';
        $this->lastName = '';
        $this->email = null;
        $this->phone = null;
        $this->street = null;
        $this->postalCode = null;
        $this->city = null;
        $this->birthDate = null;
        $this->listingConsentOn = null;
        $this->photoConsentOn = null;
        $this->publicationConsentOn = null;
        $this->user = null;
        $this->pseudonymisedOn = $today->setTime(0, 0);
    }

    public function restorePseudonymisedOn(?DateTimeImmutable $pseudonymisedOn): void
    {
        $this->pseudonymisedOn = $pseudonymisedOn?->setTime(0, 0);
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getRegisterImport(): ?RegisterImport
    {
        return $this->registerImport;
    }

    public function setRegisterImport(?RegisterImport $registerImport): void
    {
        $this->registerImport = $registerImport;
    }
}
