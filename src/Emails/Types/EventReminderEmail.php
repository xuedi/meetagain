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
use App\Repository\EventRepository;
use App\Service\Config\ConfigService;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\DateText;
use Module\Email\Contract\DateValue;
use Module\Email\Contract\DueContext;
use Module\Email\Contract\MailerInterface;
use Module\Email\Contract\ScheduledEmailInterface;
use Module\Email\Contract\ScheduledMailItem;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class EventReminderEmail extends EmailAbstract implements ScheduledEmailInterface
{
    public const string WINDOW = 'PT5H';
    private const string SAMPLE_ONLINE_URL = 'https://meet.example.org/wednesday-table';
    private const string START_PLACEHOLDER = '<ma-date-0>';

    public function __construct(
        BlocklistInterface $blocklist,
        MockSampleFactory $samples,
        MailerInterface $mailer,
        private ConfigService $config,
        private EventRepository $eventRepo,
        private EntityManagerInterface $em,
        private TranslatorInterface $translator,
    ) {
        parent::__construct($blocklist, $samples, $mailer);
    }

    public function getIdentifier(): string
    {
        return EmailType::EventReminder->value;
    }

    public function getTriggerLabel(): string
    {
        return 'admin_email_templates.trigger_event_reminder';
    }

    public function getDisplayMockData(string $locale): array
    {
        $sample = $this->samples->create($locale);

        return [
            'subject' => sprintf('Reminder: %s is today', $sample->eventTitle),
            'context' => [
                'username' => $sample->recipientName,
                'eventTitle' => $sample->eventTitle,
                'eventLocation' => $sample->eventLocation,
                'eventDate' => $sample->eventDate,
                'eventTime' => $sample->eventTime,
                'eventId' => $sample->eventId,
                'placeHtml' => $this->placeHtml($sample->eventLocation, self::SAMPLE_ONLINE_URL, $sample->eventTime, $locale),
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
            new NotificationToggleEnabledRule('eventReminder'),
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
            'eventLocation' => $event->getLocation()?->getName() ?? '',
            'eventDate' => DateValue::date($event->getStart()),
            'eventTime' => DateValue::time($event->getStart()),
            'eventId' => $event->getId(),
            'placeHtml' => $this->placeHtml($event->getLocation()?->getName(), $event->getOnlineUrl(), DateValue::time($event->getStart()), $language),
            'lang' => $language,
        ]);

        return [$email];
    }

    private function placeHtml(?string $venue, ?string $onlineUrl, DateValue $start, string $language): DateText
    {
        $html = '';
        if ($venue !== null && $venue !== '') {
            $venueHtml = sprintf('<strong>%s</strong>', htmlspecialchars($venue));
            $html .= sprintf('<p>%s</p>', $this->translator->trans('email_event_reminder.place_venue', ['%venue%' => $venueHtml], null, $language));
        }
        if ($onlineUrl !== null && $onlineUrl !== '') {
            $html .= $this->onlineSection($onlineUrl, $language);
        }

        return new DateText($html, [self::START_PLACEHOLDER => $start]);
    }

    private function onlineSection(string $onlineUrl, string $language): string
    {
        $url = htmlspecialchars($onlineUrl, ENT_QUOTES);
        $heading = htmlspecialchars($this->translator->trans('email_event_reminder.online_heading', [], null, $language));
        $hint = $this->translator->trans('email_event_reminder.online_hint', ['%time%' => self::START_PLACEHOLDER], null, $language);
        $button = htmlspecialchars($this->translator->trans('email_event_reminder.online_button', [], null, $language));
        $link = sprintf('<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', $url, $url);
        $fallback = $this->translator->trans('email_event_reminder.online_link_fallback', ['%link%' => $link], null, $language);

        return sprintf(
            '<div class="card"><p><strong>%s</strong></p><p>%s</p><p><a class="button" href="%s" target="_blank" rel="noopener noreferrer">%s</a></p><p>%s</p></div>',
            $heading,
            $hint,
            $url,
            $button,
            $fallback,
        );
    }

    public function getMaxSendBy(array $context, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $event = $context['event'] ?? null;
        if (!$event instanceof Event) {
            return null;
        }

        $budgetCutoff = $now->add(new DateInterval('PT3H'));
        $eventStart = $event->getStart();

        return $budgetCutoff < $eventStart ? $budgetCutoff : $eventStart;
    }

    public function getDueContexts(DateTimeImmutable $now): array
    {
        $events = $this->eventRepo->findEventsNeedingReminder($now, $now->add(new DateInterval(self::WINDOW)));

        $contexts = [];
        foreach ($events as $event) {
            $contexts[] = new DueContext(['event' => $event], $event->getRsvp()->toArray());
        }

        return $contexts;
    }

    public function getPreviewContexts(DateTimeImmutable $for): array
    {
        return $this->getDueContexts($for);
    }

    public function markContextSent(DueContext $context): void
    {
        /** @var Event $event */
        $event = $context->data['event'];
        $event->setEventReminderSentAt(new DateTimeImmutable());
        $this->em->flush();
    }

    public function getPlannedItems(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $events = $this->eventRepo->findEventsNeedingReminder($from->add(new DateInterval(self::WINDOW)), $to->add(new DateInterval(self::WINDOW)));

        $items = [];
        foreach ($events as $event) {
            $eligibleCount = 0;
            foreach ($event->getRsvp()->toArray() as $user) {
                try {
                    $eligible = $this->guardCheck(['user' => $user, 'event' => $event]);
                } catch (InvalidArgumentException) {
                    continue;
                }
                if ($eligible) {
                    $eligibleCount++;
                }
            }

            $items[] = new ScheduledMailItem(
                mailType: EmailType::EventReminder->value,
                label: 'Event: ' . ($event->getTitle('en') ?: ($event->getTranslation()->first() ?: null)?->getTitle() ?? ''),
                expectedTime: $event->getStart()->sub(new DateInterval(self::WINDOW)),
                expectedRecipients: $eligibleCount,
            );
        }

        return $items;
    }
}
