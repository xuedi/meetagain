<?php declare(strict_types=1);

namespace App\Emails\Types;

use App\Comment\EventTargetProvider;
use App\Emails\EmailAbstract;
use App\Emails\Guard\Rule\EventInContextRule;
use App\Emails\Guard\Rule\NotificationToggleEnabledRule;
use App\Emails\Guard\Rule\RecipientNotBlocklistedRule;
use App\Emails\Guard\Rule\RecipientUserPresentRule;
use App\Emails\Guard\Rule\UserNotificationsMasterToggleRule;
use App\Emails\MockSampleFactory;
use App\Entity\Comment;
use App\Entity\Event;
use App\Entity\User;
use App\Enum\EmailType;
use App\Enum\EventStatus;
use App\Repository\CommentRepository;
use App\Repository\EventRepository;
use App\Service\AppStateService;
use App\Service\Config\ConfigService;
use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\DueContext;
use Module\Email\Contract\MailerInterface;
use Module\Email\Contract\ScheduledEmailInterface;
use Module\Email\Contract\ScheduledMailItem;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;

readonly class EventCommentDigestEmail extends EmailAbstract implements ScheduledEmailInterface
{
    public const string DELAY = 'PT30M';
    public const string STATE_KEY_WATERMARK = 'event_comment_digest_last_id';
    private const int BATCH = 500;

    public function __construct(
        BlocklistInterface $blocklist,
        MockSampleFactory $samples,
        MailerInterface $mailer,
        private ConfigService $config,
        private CommentRepository $commentRepo,
        private EventRepository $eventRepo,
        private AppStateService $appState,
    ) {
        parent::__construct($blocklist, $samples, $mailer);
    }

    public function getIdentifier(): string
    {
        return EmailType::EventCommentDigest->value;
    }

    public function getTriggerLabel(): string
    {
        return 'admin_email_templates.trigger_event_comment_digest';
    }

    public function getDisplayMockData(string $locale): array
    {
        $sample = $this->samples->create($locale);

        return [
            'subject' => sprintf('New comments on %s', $sample->eventTitle),
            'context' => [
                'username' => $sample->recipientName,
                'eventId' => $sample->eventId,
                'eventTitle' => $sample->eventTitle,
                'commentsHtml' => $this->commentsHtml([[$sample->senderName, $sample->messageText]]),
                'host' => $sample->host,
                'lang' => $locale,
            ],
        ];
    }

    public function getGuardRules(): array
    {
        return [
            new RecipientUserPresentRule(),
            new EventInContextRule(),
            new UserNotificationsMasterToggleRule(),
            new NotificationToggleEnabledRule('attendedEventComments'),
            new RecipientNotBlocklistedRule($this->blocklist),
        ];
    }

    public function getOrigin(array $context): ?object
    {
        $event = $context['event'] ?? null;

        return $event instanceof Event ? $event : null;
    }

    public function compose(array $context): array
    {
        /** @var User $user */
        $user = $context['user'];
        /** @var Event $event */
        $event = $context['event'];
        /** @var list<Comment> $comments */
        $comments = $context['comments'] ?? [];

        $entries = [];
        foreach ($comments as $comment) {
            $entries[] = [(string) $comment->getUser()?->getName(), (string) $comment->getContent()];
        }
        $language = $user->getLocale();

        $email = new TemplatedEmail();
        $email->from($this->config->getMailerAddress());
        $email->to((string) $user->getEmail());
        $email->locale($language);
        $email->context([
            'username' => $user->getName(),
            'eventId' => $event->getId(),
            'eventTitle' => $event->getTitle($language),
            'commentsHtml' => $this->commentsHtml($entries),
            'lang' => $language,
        ]);

        return [$email];
    }

    public function getMaxSendBy(array $context, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $event = $context['event'] ?? null;

        return $event instanceof Event ? $event->getStart() : null;
    }

    public function getDueContexts(DateTimeImmutable $now): array
    {
        $watermark = $this->appState->get(self::STATE_KEY_WATERMARK);
        if ($watermark === null) {
            $this->appState->set(self::STATE_KEY_WATERMARK, (string) $this->commentRepo->findHighestId());

            return [];
        }

        $comments = $this->newComments((int) $watermark, $now);
        $contexts = $this->contexts($comments, $now);
        if ($contexts === [] && $comments !== []) {
            $this->appState->set(self::STATE_KEY_WATERMARK, (string) $this->highestId($comments));
        }

        return $contexts;
    }

    public function getPreviewContexts(DateTimeImmutable $for): array
    {
        $watermark = $this->appState->get(self::STATE_KEY_WATERMARK) ?? (string) $this->commentRepo->findHighestId();

        return $this->contexts($this->newComments((int) $watermark, $for), $for);
    }

    public function markContextSent(DueContext $context): void
    {
        $current = (int) ($this->appState->get(self::STATE_KEY_WATERMARK) ?? 0);
        $lastId = (int) $context->data['lastId'];
        if ($lastId > $current) {
            $this->appState->set(self::STATE_KEY_WATERMARK, (string) $lastId);
        }
    }

    public function getPlannedItems(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $items = [];
        foreach ($this->getPreviewContexts($to) as $context) {
            /** @var Event $event */
            $event = $context->data['event'];
            $eligible = 0;
            foreach ($context->potentialRecipients as $recipient) {
                try {
                    $eligible += $this->guardCheck(['user' => $recipient, 'event' => $event]) ? 1 : 0;
                } catch (InvalidArgumentException) {
                    continue;
                }
            }

            $items[] = new ScheduledMailItem(
                mailType: EmailType::EventCommentDigest->value,
                label: 'Comments: ' . $event->getTitle('en'),
                expectedTime: $from,
                expectedRecipients: $eligible,
            );
        }

        return $items;
    }

    /** @return list<Comment> */
    private function newComments(int $afterId, DateTimeImmutable $now): array
    {
        return $this->commentRepo->findNewForTargetType(EventTargetProvider::TYPE, $afterId, $now->sub(new DateInterval(self::DELAY)), self::BATCH);
    }

    /**
     * @param list<Comment> $comments
     * @return list<DueContext>
     */
    private function contexts(array $comments, DateTimeImmutable $now): array
    {
        if ($comments === []) {
            return [];
        }

        $byEvent = [];
        foreach ($comments as $comment) {
            if ($comment->getNotifiedAt() !== null) {
                continue;
            }
            $byEvent[(int) $comment->getTargetId()][] = $comment;
        }
        $lastId = $this->highestId($comments);

        $contexts = [];
        foreach ($this->eventRepo->findByIds(array_keys($byEvent)) as $event) {
            if (!$this->isOpen($event, $now)) {
                continue;
            }
            $eventComments = $byEvent[(int) $event->getId()] ?? [];
            $recipients = $this->recipients($event, $eventComments);
            if ($eventComments === [] || $recipients === []) {
                continue;
            }

            $contexts[] = new DueContext(['event' => $event, 'comments' => $eventComments, 'lastId' => $lastId], $recipients);
        }

        return $contexts;
    }

    private function isOpen(Event $event, DateTimeImmutable $now): bool
    {
        $visible = in_array($event->getStatus(), EventStatus::VISIBLE, true);

        return $visible && !$event->isCanceled() && $event->getStart() > $now;
    }

    /**
     * @param list<Comment> $comments
     * @return list<User>
     */
    private function recipients(Event $event, array $comments): array
    {
        $authorIds = [];
        foreach ($comments as $comment) {
            $authorIds[(int) $comment->getUser()?->getId()] = true;
        }

        $recipients = [];
        foreach ($event->getRsvp() as $attendee) {
            if ($attendee instanceof User && !isset($authorIds[(int) $attendee->getId()])) {
                $recipients[] = $attendee;
            }
        }

        return $recipients;
    }

    /** @param list<Comment> $comments */
    private function highestId(array $comments): int
    {
        $highest = 0;
        foreach ($comments as $comment) {
            $highest = max($highest, (int) $comment->getId());
        }

        return $highest;
    }

    /** @param list<array{0: string, 1: string}> $entries */
    private function commentsHtml(array $entries): string
    {
        $html = '';
        foreach ($entries as [$author, $content]) {
            $html .= sprintf('<div class="card"><p><strong>%s</strong></p><p>%s</p></div>', htmlspecialchars($author), nl2br(htmlspecialchars($content)));
        }

        return $html;
    }
}
