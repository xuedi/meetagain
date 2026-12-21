<?php declare(strict_types=1);

namespace Module\Email\Internal\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Module\Email\Contract\Attachment;
use Module\Email\Contract\QueueStatus;

#[ORM\Entity]
#[ORM\Table(name: 'mod_email_queue')]
#[ORM\Index(name: 'idx_email_queue_status', columns: ['status'])]
#[ORM\Index(name: 'idx_email_queue_status_created', columns: ['status', 'created_at'])]
#[ORM\Index(name: 'idx_email_queue_provider_message_id', columns: ['provider_message_id'])]
#[ORM\Index(name: 'idx_email_queue_claim', columns: ['claim_token'])]
class EmailQueue
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?DateTimeImmutable $createdAt = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $maxSendBy = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $providerDispatchedAt = null;

    #[ORM\Column(length: 20, enumType: QueueStatus::class)]
    private QueueStatus $status = QueueStatus::Pending;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $errorMessage = null;

    #[ORM\Column(length: 255)]
    private ?string $subject = null;

    #[ORM\Column(length: 255)]
    private ?string $sender = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $replyTo = null;

    #[ORM\Column(length: 255)]
    private ?string $recipient = null;

    #[ORM\Column(length: 2)]
    private ?string $lang = null;

    #[ORM\Column]
    private array $context = [];

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $template = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $attachments = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $renderedBody = null;

    #[ORM\Column(length: 128, nullable: true)]
    private ?string $providerMessageId = null;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $providerStatus = null;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $claimToken = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $claimedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getMaxSendBy(): ?DateTimeImmutable
    {
        return $this->maxSendBy;
    }

    public function setMaxSendBy(?DateTimeImmutable $maxSendBy): static
    {
        $this->maxSendBy = $maxSendBy;

        return $this;
    }

    public function getProviderDispatchedAt(): ?DateTimeImmutable
    {
        return $this->providerDispatchedAt;
    }

    public function setProviderDispatchedAt(?DateTimeImmutable $providerDispatchedAt): static
    {
        $this->providerDispatchedAt = $providerDispatchedAt;

        return $this;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    public function setSubject(string $subject): static
    {
        $this->subject = $subject;

        return $this;
    }

    public function getSender(): ?string
    {
        return $this->sender;
    }

    public function setSender(string $sender): static
    {
        $this->sender = $sender;

        return $this;
    }

    public function getReplyTo(): ?string
    {
        return $this->replyTo;
    }

    public function setReplyTo(?string $replyTo): static
    {
        $this->replyTo = $replyTo;

        return $this;
    }

    public function getRecipient(): ?string
    {
        return $this->recipient;
    }

    public function setRecipient(string $recipient): static
    {
        $this->recipient = $recipient;

        return $this;
    }

    public function getLang(): ?string
    {
        return $this->lang;
    }

    public function setLang(string $lang): static
    {
        $this->lang = $lang;

        return $this;
    }

    public function getContext(): array
    {
        return $this->context;
    }

    public function setContext(array $context): static
    {
        $this->context = $context;

        return $this;
    }

    public function getTemplate(): ?string
    {
        return $this->template;
    }

    public function setTemplate(?string $template): static
    {
        $this->template = $template;

        return $this;
    }

    /** @return list<Attachment> */
    public function getAttachments(): array
    {
        $attachments = array_map(Attachment::fromArray(...), $this->attachments ?? []);

        return array_values(array_filter($attachments));
    }

    /** @param list<Attachment> $attachments */
    public function setAttachments(array $attachments): static
    {
        $rows = array_map(static fn(Attachment $a): array => $a->toArray(), $attachments);
        $this->attachments = $rows === [] ? null : $rows;

        return $this;
    }

    public function getRenderedBody(): ?string
    {
        return $this->renderedBody;
    }

    public function setRenderedBody(?string $renderedBody): static
    {
        $this->renderedBody = $renderedBody;

        return $this;
    }

    public function getStatus(): QueueStatus
    {
        return $this->status;
    }

    public function setStatus(QueueStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function setErrorMessage(?string $errorMessage): static
    {
        $this->errorMessage = $errorMessage;

        return $this;
    }

    public function isPending(): bool
    {
        return $this->status === QueueStatus::Pending;
    }

    public function isSent(): bool
    {
        return $this->status === QueueStatus::Sent;
    }

    public function isFailed(): bool
    {
        return $this->status === QueueStatus::Failed;
    }

    public function isLate(): bool
    {
        return $this->status === QueueStatus::Late;
    }

    public function getProviderMessageId(): ?string
    {
        return $this->providerMessageId;
    }

    public function setProviderMessageId(?string $providerMessageId): static
    {
        $this->providerMessageId = $providerMessageId;

        return $this;
    }

    public function getProviderStatus(): ?string
    {
        return $this->providerStatus;
    }

    public function setProviderStatus(?string $providerStatus): static
    {
        $this->providerStatus = $providerStatus;

        return $this;
    }

    public function isClaimed(): bool
    {
        return $this->claimToken !== null && $this->claimedAt !== null;
    }

    public function releaseClaim(): void
    {
        $this->claimToken = null;
        $this->claimedAt = null;
    }
}
