<?php declare(strict_types=1);

namespace App\Service\Event;

use App\Emails\Types\EventCommentEmail;
use App\Entity\Event;
use App\Entity\User;
use DateTimeImmutable;

readonly class AttendeeUpdateNotifier
{
    public function __construct(
        private EventCommentEmail $email,
    ) {}

    public function countForComment(Event $event, User $author): int
    {
        return count($this->recipients($event, $author));
    }

    public function sendComment(Event $event, User $author, string $comment): int
    {
        $recipients = $this->recipients($event, $author);
        foreach ($recipients as $recipient) {
            $this->email->send([
                'user' => $recipient,
                'event' => $event,
                'authorName' => (string) $author->getName(),
                'comment' => $comment,
            ]);
        }

        return count($recipients);
    }

    /** @return list<User> */
    private function recipients(Event $event, User $author): array
    {
        if ($event->getStart() <= new DateTimeImmutable()) {
            return [];
        }

        $creatorId = $event->getUser()?->getId();
        $authorId = $author->getId();

        $recipients = [];
        foreach ($event->getRsvp() as $recipient) {
            if (!$recipient instanceof User) {
                continue;
            }
            if ($recipient->getId() === $creatorId || $recipient->getId() === $authorId) {
                continue;
            }
            if (!$this->email->guardCheck(['user' => $recipient, 'event' => $event])) {
                continue;
            }

            $recipients[] = $recipient;
        }

        return $recipients;
    }
}
