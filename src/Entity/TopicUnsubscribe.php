<?php declare(strict_types=1);

namespace App\Entity;

use App\Repository\TopicUnsubscribeRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TopicUnsubscribeRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_topic_unsubscribe', columns: ['user_id', 'topic_id'])]
class TopicUnsubscribe
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Topic $topic = null;

    #[ORM\Column]
    private ?DateTimeImmutable $createdAt = null;

    public function __construct(User $user, Topic $topic, DateTimeImmutable $createdAt)
    {
        $this->user = $user;
        $this->topic = $topic;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function getTopic(): ?Topic
    {
        return $this->topic;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }
}
