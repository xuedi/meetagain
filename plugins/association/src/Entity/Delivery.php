<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\DeliveryRepository;

#[ORM\Entity(repositoryClass: DeliveryRepository::class)]
#[ORM\Table(name: 'plg_association_delivery')]
#[ORM\UniqueConstraint(name: 'uniq_association_delivery_member', columns: ['assembly_id', 'member_id'])]
class Delivery
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Assembly::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Assembly $assembly;

    #[ORM\ManyToOne(targetEntity: Member::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Member $member;

    #[ORM\Column(length: 16, enumType: DeliveryChannel::class)]
    private DeliveryChannel $channel;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $address;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $deliveredOn = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $note = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Assembly $assembly, Member $member, DeliveryChannel $channel, ?string $address, DateTimeImmutable $now)
    {
        $this->assembly = $assembly;
        $this->member = $member;
        $this->channel = $channel;
        $this->address = $address;
        $this->createdAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAssembly(): Assembly
    {
        return $this->assembly;
    }

    public function getMember(): Member
    {
        return $this->member;
    }

    public function getChannel(): DeliveryChannel
    {
        return $this->channel;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function getDeliveredOn(): ?DateTimeImmutable
    {
        return $this->deliveredOn;
    }

    public function isPending(): bool
    {
        return $this->deliveredOn === null;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function record(DateTimeImmutable $deliveredOn, ?string $note): void
    {
        $this->deliveredOn = $deliveredOn->setTime(0, 0);
        $this->note = $note;
    }

    public function pseudonymise(): void
    {
        $this->address = null;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
