<?php declare(strict_types=1);

namespace App\Comment;

use App\Activity\ActivityService;
use App\Activity\Messages\CommentedOnEvent;
use App\Entity\Event;
use App\Entity\User;
use App\Repository\EventRepository;
use App\Repository\UserRepository;
use App\Security\Permission\Attribute\PermissionAttribute;
use App\Service\Event\AttendeeUpdateNotifier;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class EventTargetProvider implements TargetProviderInterface, SendableTargetInterface
{
    public const string TYPE = 'event';

    public function __construct(
        private EventRepository $events,
        private UserRepository $users,
        private AuthorizationCheckerInterface $authorizationChecker,
        private UrlGeneratorInterface $urlGenerator,
        private ActivityService $activityService,
        private EntityManagerInterface $em,
        private AttendeeUpdateNotifier $attendeeNotifier,
        private TranslatorInterface $translator,
    ) {}

    #[Override]
    public function getTypeKey(): string
    {
        return self::TYPE;
    }

    #[Override]
    public function getReturnUrl(int $targetId): ?string
    {
        if ($this->events->find($targetId) === null) {
            return null;
        }

        return $this->urlGenerator->generate('app_event_details', ['id' => $targetId]);
    }

    #[Override]
    public function canComment(int $targetId): bool
    {
        $event = $this->events->find($targetId);

        return $event !== null && $this->authorizationChecker->isGranted(PermissionAttribute::EVENT_COMMENT_CREATE, $event);
    }

    #[Override]
    public function onCommentCreated(int $targetId, int $userId): void
    {
        $this->activityService->log(CommentedOnEvent::TYPE, $this->em->getReference(User::class, $userId), ['event_id' => $targetId]);
    }

    #[Override]
    public function canSend(int $targetId): bool
    {
        $event = $this->events->find($targetId);

        return $event !== null && $this->authorizationChecker->isGranted(PermissionAttribute::EVENT_UPDATE, $event);
    }

    #[Override]
    public function countRecipients(int $targetId, int $authorId): int
    {
        $event = $this->events->find($targetId);
        $author = $this->users->find($authorId);
        if (!$event instanceof Event || !$author instanceof User) {
            return 0;
        }

        return $this->attendeeNotifier->countForComment($event, $author);
    }

    #[Override]
    public function send(int $targetId, int $authorId, string $content): int
    {
        $event = $this->events->find($targetId);
        $author = $this->users->find($authorId);
        if (!$event instanceof Event || !$author instanceof User) {
            return 0;
        }

        return $this->attendeeNotifier->sendComment($event, $author, $content);
    }

    #[Override]
    public function sendWording(int $recipients): SendWording
    {
        return new SendWording(
            button: $this->translator->trans('comment.event_send_button'),
            confirm: $this->translator->trans('comment.event_send_confirm', ['%count%' => $recipients]),
            sentNote: $this->translator->trans('comment.event_sent_note'),
        );
    }
}
