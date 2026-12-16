<?php declare(strict_types=1);

namespace App\Emails\Types;

use App\Emails\EmailAbstract;
use App\Emails\Guard\Rule\EventInContextRule;
use App\Emails\Guard\Rule\NotificationToggleEnabledRule;
use App\Emails\Guard\Rule\RecipientNotBlocklistedRule;
use App\Emails\Guard\Rule\RecipientUserPresentRule;
use App\Emails\Guard\Rule\UserNotificationsMasterToggleRule;
use App\Emails\MockSampleFactory;
use App\Entity\Event;
use App\Entity\User;
use App\Enum\EmailType;
use App\Service\Config\ConfigService;
use DateTimeImmutable;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\DateValue;
use Module\Email\Contract\MailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class EventAnnouncementEmail extends EmailAbstract
{
    public function __construct(
        BlocklistInterface $blocklist,
        MockSampleFactory $samples,
        MailerInterface $mailer,
        private ConfigService $config,
        private TranslatorInterface $translator,
    ) {
        parent::__construct($blocklist, $samples, $mailer);
    }

    public function getIdentifier(): string
    {
        return EmailType::EventAnnouncement->value;
    }

    public function getTriggerLabel(): string
    {
        return 'admin_email_templates.trigger_event_announcement';
    }

    public function getDisplayMockData(string $locale): array
    {
        $sample = $this->samples->create($locale);

        return [
            'subject' => sprintf('New event: %s', $sample->eventTitle),
            'context' => [
                'username' => $sample->recipientName,
                'eventTitle' => $sample->eventTitle,
                'eventTeaser' => $sample->messageText,
                'eventDate' => $sample->eventDate,
                'eventTime' => $sample->eventTime,
                'eventLocation' => $sample->eventLocation,
                'eventId' => $sample->eventId,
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
            new NotificationToggleEnabledRule('eventAnnouncements'),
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

        $language = $user->getLocale();

        $email = new TemplatedEmail();
        $email->from($this->config->getMailerAddress());
        $email->to((string) $user->getEmail());
        $email->locale($language);
        $email->context([
            'username' => $user->getName(),
            'eventTitle' => $event->getTitle($language),
            'eventTeaser' => $event->getTeaser($language),
            'eventDate' => DateValue::date($event->getStart()),
            'eventTime' => DateValue::time($event->getStart()),
            'eventLocation' => $this->place($event, $language),
            'eventId' => $event->getId(),
            'lang' => $language,
        ]);

        return [$email];
    }

    public function getMaxSendBy(array $context, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $event = $context['event'] ?? null;

        return $event instanceof Event ? $event->getStart() : null;
    }

    private function place(Event $event, string $language): string
    {
        $venue = $event->getLocation()?->getName() ?? '';
        if (!$event->isOnline()) {
            return $venue;
        }

        $online = $this->translator->trans('email_event_announcement.tag_online', [], null, $language);

        return $venue === '' ? $online : $venue . ' + ' . $online;
    }
}
