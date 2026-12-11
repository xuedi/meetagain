<?php declare(strict_types=1);

namespace App\Emails\Types;

use App\Emails\EmailAbstract;
use App\Emails\Guard\Rule\NotificationToggleEnabledRule;
use App\Emails\Guard\Rule\RecipientNotBlocklistedRule;
use App\Emails\Guard\Rule\RecipientUserPresentRule;
use App\Emails\Guard\Rule\UserHasGroupEventsThisWeekRule;
use App\Emails\Guard\Rule\WeekStartEndPresentRule;
use App\Emails\MockSampleFactory;
use App\Entity\Event;
use App\Entity\User;
use App\Enum\EmailType;
use App\Filter\Email\AudienceFilterService;
use App\Filter\Event\UserEventDigestFilterInterface;
use App\Repository\EventRepository;
use App\Repository\UserRepository;
use App\Service\AppStateService;
use App\Service\Config\ConfigService;
use App\Service\Seo\UrlOwnerService;
use DateInterval;
use DateTimeImmutable;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\DateText;
use Module\Email\Contract\DateValue;
use Module\Email\Contract\DueContext;
use Module\Email\Contract\MailerInterface;
use Module\Email\Contract\ScheduledEmailInterface;
use Module\Email\Contract\ScheduledMailItem;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class UpcomingDigestEmail extends EmailAbstract implements ScheduledEmailInterface
{
    private const string STATE_KEY_LAST_WEEK = 'upcoming_events_digest_last_week';

    /**
     * @param iterable<UserEventDigestFilterInterface> $digestFilters
     */
    public function __construct(
        BlocklistInterface $blocklist,
        MockSampleFactory $samples,
        MailerInterface $mailer,
        private ConfigService $config,
        private EventRepository $eventRepo,
        private UserRepository $userRepo,
        private AppStateService $appStateService,
        #[AutowireIterator(UserEventDigestFilterInterface::class)]
        private iterable $digestFilters,
        private AudienceFilterService $audience,
        private TranslatorInterface $translator,
        private UrlOwnerService $urlOwner,
    ) {
        parent::__construct($blocklist, $samples, $mailer);
    }

    public function getIdentifier(): string
    {
        return EmailType::UpcomingEvents->value;
    }

    public function getTriggerLabel(): string
    {
        return 'admin_email_templates.trigger_upcoming_events';
    }

    public function getDisplayMockData(string $locale): array
    {
        $sample = $this->samples->create($locale);

        return [
            'subject' => 'Upcoming events this week',
            'context' => [
                'username' => $sample->recipientName,
                'eventsHtml' => $this->samples->eventsHtml($sample),
                'host' => $sample->host,
                'lang' => $locale,
            ],
        ];
    }

    public function getGuardRules(): array
    {
        return [
            new RecipientUserPresentRule(),
            new WeekStartEndPresentRule(),
            new NotificationToggleEnabledRule('upcomingEvents'),
            new RecipientNotBlocklistedRule($this->blocklist),
            new UserHasGroupEventsThisWeekRule($this->eventRepo, $this->digestFilters),
        ];
    }

    public function compose(array $context): array
    {
        /** @var User $user */
        $user = $context['user'];
        $weekStart = $context['weekStart'];
        $weekEnd = $context['weekEnd'];

        $events = $this->eventRepo->findUpcomingEventsNotRsvpdByUser($weekStart, $weekEnd, $user);
        $events = $this->applyDigestFilters($events, $user);

        if ($events === []) {
            return [];
        }

        $eventsHtml = $this->renderEventsHtml($events, $user);
        $language = $user->getLocale();

        $email = new TemplatedEmail();
        $email->from($this->config->getMailerAddress());
        $email->to((string) $user->getEmail());
        $email->locale($language);
        $email->context([
            'username' => $user->getName(),
            'eventsHtml' => $eventsHtml,
            'lang' => $language,
        ]);

        return [$email];
    }

    public function getMaxSendBy(array $context, DateTimeImmutable $now): ?DateTimeImmutable
    {
        return $now->add(new DateInterval('PT4H'));
    }

    public function getDueContexts(DateTimeImmutable $now): array
    {
        $dayOfWeek = (int) $now->format('w');
        $currentHour = (int) $now->format('H');

        if ($dayOfWeek !== 0 || $currentHour !== 12) {
            return [];
        }

        $weekKey = $now->modify('+1 day')->format('W');
        if ($this->appStateService->get(self::STATE_KEY_LAST_WEEK) === $weekKey) {
            return [];
        }

        $weekStart = $now->modify('+1 day');
        $weekEnd = $now->modify('+8 days');
        $allUsers = $this->audience->installationWideAudience($this->userRepo->findAnnouncementSubscribers());

        return [new DueContext(['week' => $weekKey, 'weekStart' => $weekStart, 'weekEnd' => $weekEnd], $allUsers)];
    }

    public function getPreviewContexts(DateTimeImmutable $for): array
    {
        $weekKey = $for->modify('+1 day')->format('W');
        $weekStart = $for->modify('+1 day');
        $weekEnd = $for->modify('+8 days');
        $allUsers = $this->audience->installationWideAudience($this->userRepo->findAnnouncementSubscribers());

        return [new DueContext(['week' => $weekKey, 'weekStart' => $weekStart, 'weekEnd' => $weekEnd], $allUsers)];
    }

    public function markContextSent(DueContext $context): void
    {
        $this->appStateService->set(self::STATE_KEY_LAST_WEEK, $context->data['week']);
    }

    public function getPlannedItems(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $nextSunday = $this->findNextSundayNoon($from, $to);
        if ($nextSunday === null) {
            return [];
        }

        $weekKey = $nextSunday->modify('+1 day')->format('W');
        if ($this->appStateService->get(self::STATE_KEY_LAST_WEEK) === $weekKey) {
            return [];
        }

        $weekStart = $nextSunday->modify('+1 day');
        $weekEnd = $nextSunday->modify('+8 days');
        $allUsers = $this->audience->installationWideAudience($this->userRepo->findAnnouncementSubscribers());
        $allEvents = $this->eventRepo->findUpcomingEventsWithRsvp($weekStart, $weekEnd);

        $eligibleCount = 0;
        foreach ($allUsers as $user) {
            if (!$user->getNotificationSettings()->upcomingEvents) {
                continue;
            }
            $candidateEvents = [];
            foreach ($allEvents as $event) {
                if ($event->hasRsvp($user)) {
                    continue;
                }
                $candidateEvents[] = $event;
            }
            $candidateEvents = $this->applyDigestFilters($candidateEvents, $user);
            if ($candidateEvents !== []) {
                $eligibleCount++;
            }
        }

        return [new ScheduledMailItem(
            mailType: EmailType::UpcomingEvents->value,
            label: 'Weekly Digest',
            expectedTime: $nextSunday,
            expectedRecipients: $eligibleCount,
        )];
    }

    private function findNextSundayNoon(DateTimeImmutable $from, DateTimeImmutable $to): ?DateTimeImmutable
    {
        $candidate = $from->setTime(12, 0, 0);
        while ($candidate <= $to) {
            if ((int) $candidate->format('w') === 0) {
                return $candidate;
            }
            $candidate = $candidate->modify('+1 day');
        }

        return null;
    }

    /**
     * @param array<Event> $events
     * @return array<Event>
     */
    private function applyDigestFilters(array $events, User $user): array
    {
        foreach ($this->digestFilters as $filter) {
            $events = $filter->filterForUser($events, $user);
            if ($events === []) {
                return [];
            }
        }

        return $events;
    }

    /**
     * @param array<Event> $events
     */
    private function renderEventsHtml(array $events, User $user): DateText
    {
        $lang = $user->getLocale();
        $moreInfo = htmlspecialchars($this->translator->trans('email_upcoming_events.button_more_info', [], null, $lang));
        $rsvp = htmlspecialchars($this->translator->trans('email_upcoming_events.button_rsvp', [], null, $lang));
        $online = htmlspecialchars($this->translator->trans('email_upcoming_events.tag_online', [], null, $lang));

        $html = '';
        $dates = [];
        foreach ($events as $event) {
            $title = htmlspecialchars($event->getTitle($lang));
            $location = htmlspecialchars($event->getLocation()?->getName() ?? '');
            if ($event->isOnline()) {
                $location = $location === '' ? $online : $location . ' + ' . $online;
            }
            $date = sprintf('<ma-date-%d>', count($dates));
            $dates[$date] = DateValue::dateTime($event->getStart());
            $host = $this->urlOwner->getOwnerHost('app_event_details', ['id' => $event->getId()]);
            $url = sprintf('%s/%s/event/%s', $host, $lang, $event->getId());

            $html .= sprintf(
                '<div class="card"><p><strong>%s</strong></p><p>%s - %s</p><p><a href="%s">%s</a> &nbsp; <a href="%s#rsvp">%s</a></p></div>',
                $title,
                $date,
                $location,
                $url,
                $moreInfo,
                $url,
                $rsvp,
            );
        }

        return new DateText($html, $dates);
    }
}
