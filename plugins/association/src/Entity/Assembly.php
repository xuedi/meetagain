<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use App\Entity\Event;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Plugin\Association\Repository\AssemblyRepository;
use SortDirection;

#[ORM\Entity(repositoryClass: AssemblyRepository::class)]
#[ORM\Table(name: 'plg_association_assembly')]
#[ORM\UniqueConstraint(name: 'uniq_association_assembly_event', columns: ['event_id'])]
class Assembly
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Organization $organization;

    #[ORM\ManyToOne(targetEntity: Event::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Event $event = null;

    #[ORM\Column(length: 191)]
    private string $title = '';

    #[ORM\Column(length: 8, enumType: Body::class, options: ['default' => 'members'])]
    private Body $body = Body::Members;

    #[ORM\Column(length: 16, enumType: AssemblyForm::class)]
    private AssemblyForm $form = AssemblyForm::InPerson;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $startsAt = null;

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $place = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $respondBy = null;

    #[ORM\Column(length: 24, nullable: true, enumType: ResolutionKind::class)]
    private ?ResolutionKind $circularKind = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $circularWording = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $accessInstructions = null;

    #[ORM\Column(length: 8)]
    private string $locale;

    #[ORM\Column(length: 16, enumType: AssemblyState::class)]
    private AssemblyState $state = AssemblyState::Draft;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $cancelledAt = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    /** @var Collection<int, AgendaItem> */
    #[ORM\OneToMany(targetEntity: AgendaItem::class, mappedBy: 'assembly', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => SortDirection::Ascending, 'id' => SortDirection::Ascending])]
    private Collection $agenda;

    #[ORM\OneToOne(targetEntity: Convocation::class, mappedBy: 'assembly')]
    private ?Convocation $convocation = null;

    #[ORM\OneToOne(targetEntity: Meeting::class, mappedBy: 'assembly')]
    private ?Meeting $meeting = null;

    public function __construct(Organization $organization, string $locale, DateTimeImmutable $now, Body $body = Body::Members)
    {
        $this->organization = $organization;
        $this->body = $body;
        $this->locale = $locale;
        $this->createdAt = $now;
        $this->agenda = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getEvent(): ?Event
    {
        return $this->event;
    }

    public function setEvent(?Event $event): void
    {
        $this->event = $event;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getBody(): Body
    {
        return $this->body;
    }

    public function isBoard(): bool
    {
        return $this->body === Body::Board;
    }

    public function getForm(): AssemblyForm
    {
        return $this->form;
    }

    public function setForm(AssemblyForm $form): void
    {
        $this->form = $form;
    }

    public function isCircular(): bool
    {
        return $this->form === AssemblyForm::Circular;
    }

    public function isGeneralMeeting(): bool
    {
        return $this->body === Body::Members && !$this->isCircular();
    }

    public function getStartsAt(): ?DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function setStartsAt(?DateTimeImmutable $startsAt): void
    {
        $this->startsAt = $startsAt;
    }

    public function getPlace(): ?string
    {
        return $this->place;
    }

    public function setPlace(?string $place): void
    {
        $this->place = $place;
    }

    public function getRespondBy(): ?DateTimeImmutable
    {
        return $this->respondBy;
    }

    public function setRespondBy(?DateTimeImmutable $respondBy): void
    {
        $this->respondBy = $respondBy?->setTime(0, 0);
    }

    public function getCircularKind(): ?ResolutionKind
    {
        return $this->circularKind;
    }

    public function setCircularKind(?ResolutionKind $circularKind): void
    {
        $this->circularKind = $circularKind;
    }

    public function getCircularWording(): ?string
    {
        return $this->circularWording;
    }

    public function setCircularWording(?string $circularWording): void
    {
        $this->circularWording = $circularWording;
    }

    public function meetingStartsAt(): ?DateTimeImmutable
    {
        if ($this->isCircular()) {
            return null;
        }

        return $this->isBoard() ? $this->startsAt : $this->event?->getStart();
    }

    public function getAccessInstructions(): ?string
    {
        return $this->accessInstructions;
    }

    public function setAccessInstructions(?string $accessInstructions): void
    {
        $this->accessInstructions = $accessInstructions;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }

    public function getStoredState(): AssemblyState
    {
        return $this->state;
    }

    public function stateAt(DateTimeImmutable $now): AssemblyState
    {
        if ($this->state !== AssemblyState::Convened) {
            return $this->state;
        }
        if ($this->isCircular()) {
            return $this->meeting?->isClosed() === true ? AssemblyState::Held : AssemblyState::Convened;
        }
        $startsAt = $this->convocation?->getMeetingStartsAt();

        return $startsAt !== null && $startsAt <= $now ? AssemblyState::Held : AssemblyState::Convened;
    }

    public function isDraft(): bool
    {
        return $this->state === AssemblyState::Draft;
    }

    public function convene(Convocation $convocation): void
    {
        $this->convocation = $convocation;
        $this->state = AssemblyState::Convened;
    }

    public function cancel(DateTimeImmutable $now): void
    {
        $this->state = AssemblyState::Cancelled;
        $this->cancelledAt = $now;
    }

    public function getCancelledAt(): ?DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @return list<AgendaItem>
     */
    public function getAgenda(): array
    {
        return array_values($this->agenda->toArray());
    }

    public function addAgendaItem(AgendaItem $item): void
    {
        $this->agenda->add($item);
    }

    public function appendSupplement(string $title, ?string $description): AgendaItem
    {
        $item = new AgendaItem($this, count($this->agenda) + 1, $title, $description, true);
        $this->agenda->add($item);

        return $item;
    }

    public function removeAgendaItem(AgendaItem $item): void
    {
        $this->agenda->removeElement($item);
    }

    public function getConvocation(): ?Convocation
    {
        return $this->convocation;
    }

    public function getMeeting(): ?Meeting
    {
        return $this->meeting;
    }

    public function hold(Meeting $meeting): void
    {
        $this->meeting = $meeting;
    }
}
