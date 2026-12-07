<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection as Rows;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\NoticeRepository;

#[ORM\Entity(repositoryClass: NoticeRepository::class)]
#[ORM\Table(name: 'plg_association_notice')]
class Notice
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Member $payer;

    #[ORM\Column(length: 16, enumType: NoticeKind::class)]
    private NoticeKind $kind;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    private int $level = 0;

    #[ORM\ManyToOne(targetEntity: DuesRun::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?DuesRun $run = null;

    /**
     * @var Rows<int, Charge>
     */
    #[ORM\ManyToMany(targetEntity: Charge::class)]
    #[ORM\JoinTable(name: 'plg_association_notice_charge')]
    #[ORM\JoinColumn(name: 'notice_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'charge_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Rows $charges;

    #[ORM\Column]
    private int $amount;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $dueOn;

    #[ORM\Column(length: 16, enumType: DeliveryChannel::class)]
    private DeliveryChannel $channel;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $sentOn = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    /**
     * @param list<Charge> $charges
     */
    public function __construct(
        Member $payer,
        NoticeKind $kind,
        array $charges,
        int $amount,
        DateTimeImmutable $dueOn,
        DeliveryChannel $channel,
        DateTimeImmutable $createdAt,
    ) {
        $this->organization = $payer->getOrganization();
        $this->payer = $payer;
        $this->kind = $kind;
        $this->charges = new ArrayCollection($charges);
        $this->amount = $amount;
        $this->dueOn = $dueOn->setTime(0, 0);
        $this->channel = $channel;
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

    public function getPayer(): Member
    {
        return $this->payer;
    }

    public function getKind(): NoticeKind
    {
        return $this->kind;
    }

    public function getLevel(): int
    {
        return $this->level;
    }

    public function setLevel(int $level): void
    {
        $this->level = $level;
    }

    public function getRun(): ?DuesRun
    {
        return $this->run;
    }

    public function setRun(?DuesRun $run): void
    {
        $this->run = $run;
    }

    /**
     * @return list<Charge>
     */
    public function getCharges(): array
    {
        return array_values($this->charges->toArray());
    }

    public function names(Charge $charge): bool
    {
        return $this->charges->contains($charge);
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getDueOn(): DateTimeImmutable
    {
        return $this->dueOn;
    }

    public function getChannel(): DeliveryChannel
    {
        return $this->channel;
    }

    public function getSentOn(): ?DateTimeImmutable
    {
        return $this->sentOn;
    }

    public function isSent(): bool
    {
        return $this->sentOn !== null;
    }

    public function markSent(DateTimeImmutable $sentOn): void
    {
        $this->sentOn = $sentOn->setTime(0, 0);
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
