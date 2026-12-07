<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\BankEntryRepository;

#[ORM\Entity(repositoryClass: BankEntryRepository::class)]
#[ORM\Table(name: 'plg_association_bank_entry')]
#[ORM\UniqueConstraint(name: 'uniq_association_bank_entry_fingerprint', columns: ['organization_id', 'fingerprint'])]
#[ORM\Index(name: 'idx_association_bank_entry_end_to_end', columns: ['end_to_end_id'])]
class BankEntry
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\ManyToOne(targetEntity: BankStatement::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?BankStatement $statement;

    #[ORM\Column(length: 64)]
    private string $fingerprint;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $bankReference = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $bookedOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $valueOn = null;

    #[ORM\Column]
    private int $amount;

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column(length: 140, nullable: true)]
    private ?string $counterpartyName = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $counterpartyIban = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $remittance = null;

    #[ORM\Column(length: 35, nullable: true)]
    private ?string $endToEndId = null;

    #[ORM\Column(length: 35, nullable: true)]
    private ?string $mandateReference = null;

    #[ORM\Column(length: 4, nullable: true)]
    private ?string $returnReason = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $reversal = false;

    #[ORM\Column(length: 16, nullable: true, enumType: EntryAssignment::class)]
    private ?EntryAssignment $assignment = null;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Member $suggestedPayer = null;

    /**
     * @var list<int>
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $suggestedCharges = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(
        Organization $organization,
        ?BankStatement $statement,
        string $fingerprint,
        DateTimeImmutable $bookedOn,
        int $amount,
        string $currency,
        DateTimeImmutable $createdAt,
    ) {
        $this->organization = $organization;
        $this->statement = $statement;
        $this->fingerprint = $fingerprint;
        $this->bookedOn = $bookedOn->setTime(0, 0);
        $this->amount = $amount;
        $this->currency = $currency;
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

    public function getStatement(): ?BankStatement
    {
        return $this->statement;
    }

    public function getFingerprint(): string
    {
        return $this->fingerprint;
    }

    public function getBankReference(): ?string
    {
        return $this->bankReference;
    }

    public function setBankReference(?string $bankReference): void
    {
        $this->bankReference = $bankReference;
    }

    public function getBookedOn(): DateTimeImmutable
    {
        return $this->bookedOn;
    }

    public function getValueOn(): ?DateTimeImmutable
    {
        return $this->valueOn;
    }

    public function setValueOn(?DateTimeImmutable $valueOn): void
    {
        $this->valueOn = $valueOn?->setTime(0, 0);
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function isCredit(): bool
    {
        return $this->amount > 0;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getCounterpartyName(): ?string
    {
        return $this->counterpartyName;
    }

    public function setCounterpartyName(?string $counterpartyName): void
    {
        $this->counterpartyName = $counterpartyName;
    }

    public function getEncryptedCounterpartyIban(): ?string
    {
        return $this->counterpartyIban;
    }

    public function setEncryptedCounterpartyIban(?string $counterpartyIban): void
    {
        $this->counterpartyIban = $counterpartyIban;
    }

    public function getRemittance(): ?string
    {
        return $this->remittance;
    }

    public function setRemittance(?string $remittance): void
    {
        $this->remittance = $remittance;
    }

    public function getEndToEndId(): ?string
    {
        return $this->endToEndId;
    }

    public function setEndToEndId(?string $endToEndId): void
    {
        $this->endToEndId = $endToEndId;
    }

    public function getMandateReference(): ?string
    {
        return $this->mandateReference;
    }

    public function setMandateReference(?string $mandateReference): void
    {
        $this->mandateReference = $mandateReference;
    }

    public function getReturnReason(): ?string
    {
        return $this->returnReason;
    }

    public function setReturnReason(?string $returnReason): void
    {
        $this->returnReason = $returnReason;
    }

    public function isReversal(): bool
    {
        return $this->reversal;
    }

    public function setReversal(bool $reversal): void
    {
        $this->reversal = $reversal;
    }

    public function isReturn(): bool
    {
        return $this->reversal || $this->returnReason !== null;
    }

    public function getAssignment(): ?EntryAssignment
    {
        return $this->assignment;
    }

    public function assign(?EntryAssignment $assignment): void
    {
        $this->assignment = $assignment;
        if ($assignment !== null) {
            $this->suggestedPayer = null;
            $this->suggestedCharges = null;
        }
    }

    public function getSuggestedPayer(): ?Member
    {
        return $this->suggestedPayer;
    }

    /**
     * @return list<int>
     */
    public function getSuggestedCharges(): array
    {
        return $this->suggestedCharges ?? [];
    }

    /**
     * @param list<int> $chargeIds
     */
    public function suggest(?Member $payer, array $chargeIds): void
    {
        $this->suggestedPayer = $payer;
        $this->suggestedCharges = $chargeIds === [] ? null : $chargeIds;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
