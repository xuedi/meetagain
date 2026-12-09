<?php declare(strict_types=1);

namespace Plugin\Association\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'plg_association_agenda_item')]
class AgendaItem
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Assembly::class, inversedBy: 'agenda')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Assembly $assembly;

    #[ORM\Column]
    private int $position;

    #[ORM\Column(length: 191)]
    private string $title;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description;

    #[ORM\Column(options: ['default' => false])]
    private bool $supplement;

    #[ORM\OneToOne(targetEntity: Motion::class, mappedBy: 'agendaItem')]
    private ?Motion $motion = null;

    public function __construct(Assembly $assembly, int $position, string $title, ?string $description, bool $supplement = false)
    {
        $this->assembly = $assembly;
        $this->position = $position;
        $this->title = $title;
        $this->description = $description;
        $this->supplement = $supplement;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAssembly(): Assembly
    {
        return $this->assembly;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function isSupplement(): bool
    {
        return $this->supplement;
    }

    public function getMotion(): ?Motion
    {
        return $this->motion;
    }

    public function setMotion(?Motion $motion): void
    {
        $this->motion = $motion;
    }
}
