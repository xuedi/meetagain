<?php declare(strict_types=1);

namespace App\Controller\Admin;

use App\Activity\ActivityService;
use App\Activity\Messages\AdminEventCancelled;
use App\Activity\Messages\AdminEventCreated;
use App\Activity\Messages\AdminEventDeleted;
use App\Activity\Messages\AdminEventEdited;
use App\Admin\Navigation\AdminLink;
use App\Admin\Navigation\AdminNavigationConfig;
use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\Actions\AdminTopActionDropdown;
use App\Admin\Top\Actions\AdminTopActionDropdownOption;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Admin\Top\Infos\AdminTopInfoText;
use App\Emails\Types\SeriesRescheduledEmail;
use App\Entity\Event;
use App\Entity\EventSeries;
use App\Entity\Host;
use App\Entity\Image;
use App\Entity\User;
use App\EntityActionDispatcher;
use App\Enum\EntityAction;
use App\Enum\EventAnnouncementState;
use App\Enum\EventInterval;
use App\Enum\EventType as EventTypeEnum;
use App\Enum\ImageType;
use App\Enum\RecurrenceMode;
use App\Enum\RecurrenceOrdinal;
use App\Enum\RecurrencePeriod;
use App\Enum\Weekday;
use App\Event\BallotLocationChoice;
use App\Event\LocationChoiceService;
use App\Exception\Event\InvalidRecurrencePatternException;
use App\Filter\Admin\Event\AdminEventListFilterService;
use App\Filter\Admin\Host\AdminHostListFilterService;
use App\Form\EventType;
use App\Form\LocationType;
use App\Security\Permission\Attribute\PermissionAttribute;
use App\Service\Config\LanguageService;
use App\Service\Event\Announcer;
use App\Service\Event\EventService;
use App\Service\Event\RecurrenceBuilderStateResolver;
use App\Service\Event\RecurrenceDescriber;
use App\Service\Event\RecurrencePreviewService;
use App\Service\Event\RecurrenceResolver;
use App\Service\Event\RecurringService;
use App\Service\Media\ImageLocationService;
use App\Service\Media\ImageService;
use App\Service\Seo\EventCanonicalRebuildService;
use App\ValueObject\RecurrenceBuilderState;
use App\ValueObject\ScheduleChange;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Module\Ballot\Contract\BallotView;
use Module\Task\Contract\TriggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AuthenticationCredentialsNotFoundException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/events')]
#[IsGranted('ROLE_ORGANIZER')]
final class EventController extends AbstractController implements AdminNavigationInterface
{
    private const string DEFAULT_TIME = 'upcoming';
    private const string TIME_PAST = 'past';
    private const string TIME_ALL = 'all';

    /** @var array<string, string|null> Upcoming options and the forward window each applies to the event start. */
    private const array UPCOMING_WINDOWS = [
        'upcoming' => null,
        'week' => '+1 week',
        'month' => '+1 month',
        'year' => '+1 year',
    ];

    public function __construct(
        private readonly ImageService $imageService,
        private readonly EntityManagerInterface $entityManager,
        private readonly LanguageService $languageService,
        private readonly EventService $eventService,
        private readonly AdminEventListFilterService $eventFilterService,
        private readonly AdminHostListFilterService $hostFilterService,
        private readonly EntityActionDispatcher $entityActionDispatcher,
        private readonly ActivityService $activityService,
        private readonly ImageLocationService $imageLocationService,
        private readonly TranslatorInterface $translator,
        private readonly SeriesRescheduledEmail $seriesRescheduledEmail,
        private readonly EventCanonicalRebuildService $canonicalRebuildService,
        private readonly RecurrencePreviewService $recurrencePreviewService,
        private readonly RecurrenceResolver $recurrenceResolver,
        private readonly RecurrenceDescriber $recurrenceDescriber,
        private readonly RecurrenceBuilderStateResolver $recurrenceBuilderStateResolver,
        private readonly LocationChoiceService $locationChoices,
        private readonly TriggerInterface $tasks,
        private readonly Announcer $announcer,
    ) {}

    public function getAdminNavigation(): ?AdminNavigationConfig
    {
        return new AdminNavigationConfig(
            section: 'admin_shell.section_content',
            links: [
                new AdminLink(label: 'admin_shell.menu_event', route: 'app_admin_event', active: 'event', role: 'ROLE_ORGANIZER'),
            ],
            sectionPriority: 50,
        );
    }

    #[Route('/recurrence/preview', name: 'app_admin_event_recurrence_preview', methods: ['GET'])]
    public function recurrencePreview(Request $request): JsonResponse
    {
        $mode = RecurrenceMode::tryFrom((string) $request->query->get('mode'));
        $period = RecurrencePeriod::tryFrom((string) $request->query->get('period'));
        $after = DateTimeImmutable::createFromFormat('Y-m-d', (string) $request->query->get('after')) ?: new DateTimeImmutable('today');

        if (!$mode instanceof RecurrenceMode || !$period instanceof RecurrencePeriod) {
            return $this->json(['error' => 'invalid_parameters'], Response::HTTP_BAD_REQUEST);
        }

        $query = $request->query->all();
        $ordinals = array_map(static fn(mixed $value): ?RecurrenceOrdinal => RecurrenceOrdinal::tryFrom((int) $value), (array) ($query['ordinal'] ?? []));
        $weekdays = array_map(static fn(mixed $value): ?Weekday => Weekday::tryFrom((string) $value), (array) ($query['weekday'] ?? []));
        $state = $this->recurrenceBuilderStateResolver->resolve(
            mode: $mode,
            period: $period,
            ordinals: array_values(array_filter($ordinals)),
            weekdays: array_values(array_filter($weekdays)),
            daysOfMonth: array_values(array_map(static fn(mixed $value): int => (int) $value, (array) ($query['day'] ?? []))),
            fallbackWeekday: Weekday::fromDate($after),
        );

        try {
            $candidates = $this->recurrencePreviewService->candidates($state, $after, $request->getLocale());
        } catch (InvalidRecurrencePatternException) {
            return $this->json(['error' => 'invalid_parameters'], Response::HTTP_BAD_REQUEST);
        }

        return $this->json($this->recurrenceStatePayload($state) + ['candidates' => $candidates]);
    }

    #[Route('', name: 'app_admin_event')]
    public function list(Request $request): Response
    {
        $filterResult = $this->eventFilterService->getEventIdFilter();
        $eventIds = $filterResult->getEventIds();
        $allEvents = $this->eventService->findAllForAdmin($eventIds);

        $now = new DateTimeImmutable();
        $time = $request->query->getString('time', self::DEFAULT_TIME);
        if (!in_array($time, $this->timeOptions(), true)) {
            $time = self::DEFAULT_TIME;
        }
        $typeFilter = $request->query->getInt('type') ?: null;
        $scheduleFilter = $request->query->getString('schedule');
        if (!in_array($scheduleFilter, ['onetime', 'series'], true)) {
            $scheduleFilter = 'all';
        }

        $events = array_values(array_filter($allEvents, fn(Event $e) => $this->matchesFilters($e, $now, $time, $typeFilter, $scheduleFilter)));
        if ($time === self::TIME_PAST) {
            $events = array_reverse($events);
        }

        $canceledCount = 0;
        foreach ($events as $event) {
            if (!$event->isCanceled()) {
                continue;
            }
            $canceledCount++;
        }

        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', count($events), $this->translator->trans('admin_event.summary_total'))),
        ];
        if (count($events) !== count($allEvents)) {
            $info[] = new AdminTopInfoHtml(sprintf(
                '<strong>%d</strong>&nbsp;%s',
                count($allEvents),
                $this->translator->trans('admin_event.summary_total_all'),
            ));
        }
        if ($canceledCount > 0) {
            $info[] = new AdminTopInfoHtml(sprintf(
                '<span class="tag is-warning is-medium"><strong>%d</strong>&nbsp;%s</span>',
                $canceledCount,
                $this->translator->trans('admin_event.summary_canceled'),
            ));
        }

        $actions = [
            $this->buildTimeDropdown($allEvents, $now, $time, $typeFilter, $scheduleFilter),
            $this->buildTypeDropdown($allEvents, $now, $time, $typeFilter, $scheduleFilter),
            $this->buildScheduleDropdown($allEvents, $now, $time, $typeFilter, $scheduleFilter),
            new AdminTopActionButton(
                label: $this->translator->trans('admin_event.page_title_new'),
                target: $this->generateUrl('app_admin_event_add'),
                icon: 'plus',
            ),
        ];

        return $this->render('admin/event/list.html.twig', [
            'nextEvent' => $this->eventService->getNextEventId($eventIds),
            'events' => $events,
            'rsvpCounts' => $this->eventService->getRsvpCounts($eventIds),
            'active' => 'event',
            'adminTop' => new AdminTop(info: $info, actions: $actions),
        ]);
    }

    #[Route('/{id}/edit', name: 'app_admin_event_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Event $event): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::EVENT_UPDATE, $event);

        if (!$this->eventFilterService->isEventAccessible($event->getId())) {
            throw $this->createAccessDeniedException('This event is not accessible in the current context');
        }

        $form = $this->createForm(EventType::class, $event);

        if ($request->isMethod('GET')) {
            $form->get('location')->setData($this->locationChoices->activeValueFor($event) ?? (string) $event->getLocation()?->getId());
            $form->get('host')->setData($event->getHost());
        }

        $oldStart = $event->getStart();
        $oldStop = $event->getStop();
        $oldRule = $event->getSeries()?->getRule();
        $oldRuleSpec = $event->getSeries()?->getRuleSpec();

        // TODO: simplify with vanilla symfony components now the cascading flush effect is fixed
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && !$request->request->has('reschedule_cancel')) {
            $user = $this->getAuthedUser();

            $isSeries = $event->getSeries() !== null;
            $newRule = $form->get('seriesRule')->getData();
            $newRuleSpec = $this->resolveSubmittedRuleSpec($form, $newRule);
            $seriesName = trim((string) $form->get('seriesName')->getData());
            $ruleChanged = $oldRule !== $newRule || $oldRuleSpec !== $newRuleSpec;

            if (!$isSeries && !$this->validateSeriesName($form)) {
                $this->entityManager->refresh($event);

                return $this->renderEditPage($event, $form);
            }

            $change = new ScheduleChange(
                oldStart: $oldStart,
                oldStop: $oldStop,
                oldRule: $oldRule,
                oldRuleSpec: $oldRuleSpec,
                newStart: $event->getStart(),
                newStop: $event->getStop(),
                newRule: $newRule,
                newRuleSpec: $newRuleSpec,
            );
            $wantsRealign = $form->get('allFollowing')->getData() === true && $isSeries && $change->isChanged();
            $ruleChangeForcesConfirm = $isSeries && $ruleChanged;

            if (($wantsRealign || $ruleChangeForcesConfirm) && !$request->request->has('reschedule_confirm')) {
                $plan = $this->eventService->planRealignment($event, $change);
                if (!$plan->isEmpty() || $ruleChangeForcesConfirm) {
                    $pendingImageDropped = $form->get('image')->getData() instanceof UploadedFile;
                    $this->entityManager->refresh($event);

                    return $this->render('admin/event/reschedule_confirm.html.twig', [
                        'active' => 'event',
                        'event' => $event,
                        'plan' => $plan,
                        'change' => $change,
                        'seriesClosing' => $isSeries && $newRule === null,
                        'payload' => $request->request->all(),
                        'pendingImageDropped' => $pendingImageDropped,
                    ]);
                }
            }

            $event->setInitial(true);
            $event->setUser($user);

            if ($isSeries) {
                $series = $event->getSeries();
                if ($seriesName !== '') {
                    $series->setName($seriesName);
                }
                if ($ruleChanged) {
                    $series->setRule($newRule);
                    $series->setRuleSpec($newRuleSpec);
                }
            } elseif ($newRule instanceof EventInterval) {
                $event->setSeries($this->createSeries($seriesName, $newRule, $newRuleSpec));
            }

            $venueProvider = $this->locationChoices->apply($event, (string) $form->get('location')->getData());

            $hiddenHosts = $event
                ->getHost()
                ->filter(fn(Host $host): bool => !$this->hostFilterService->isHostAccessible((int) $host->getId()))
                ->toArray();
            $event->getHost()->clear();
            foreach ($hiddenHosts as $host) {
                $event->addHost($host);
            }
            $hostsData = $form->get('host')->getData();
            if (is_iterable($hostsData)) {
                foreach ($hostsData as $host) {
                    if (!$host instanceof Host) {
                        continue;
                    }

                    $event->addHost($host);
                }
            }

            $image = null;
            $oldPreviewId = $event->getPreviewImage()?->getId();
            $imageData = $form->get('image')->getData();
            if ($imageData instanceof UploadedFile) {
                $image = $this->imageService->upload($imageData, $user, ImageType::EventTeaser);
            }
            if ($image instanceof Image) {
                $event->setPreviewImage($image);
            }

            foreach ($this->languageService->getAdminFilteredEnabledCodes() as $languageCode) {
                $this->eventService->applyTranslation(
                    $event,
                    $languageCode,
                    title: $form->get("title-{$languageCode}")->getData() ?? '',
                    teaser: $form->get("teaser-{$languageCode}")->getData() ?? '',
                    metaDescription: (string) $form->get("metaDescription-{$languageCode}")->getData(),
                    description: $form->get("description-{$languageCode}")->getData() ?? '',
                );
            }

            $this->entityManager->persist($event);
            $this->entityManager->flush();
            if ($event->getSeries() !== null) {
                $this->tasks->runSoon(RecurringService::IDENTIFIER);
            }

            $this->activityService->log(AdminEventEdited::TYPE, $user, ['event_id' => $event->getId()]);
            $this->entityActionDispatcher->dispatch(EntityAction::UpdateEvent, $event->getId());
            $this->locationChoices->commit($event, $venueProvider, $this->ballotTerms($form));

            if ($image instanceof Image) {
                $this->imageService->createThumbnails($image, ImageType::EventTeaser);
                if ($oldPreviewId !== null) {
                    $this->imageLocationService->removeLocation($oldPreviewId, ImageType::EventTeaser, $event->getId());
                }
                $this->imageLocationService->addLocation($image->getId(), ImageType::EventTeaser, $event->getId());
            }

            $syncCount = 0;
            if ($form->get('allFollowing')->getData() === true) {
                $syncCount = $this->eventService->updateRecurringEvents($event, $oldStart);
            } else {
                $this->eventService->fillUntitledFollowers($event);
            }

            // A confirmed rule change realigns without allFollowing; closing the series never realigns
            $executesRealign = $wantsRealign || $isSeries && $ruleChanged && $newRule !== null;
            if ($executesRealign) {
                $result = $this->eventService->executeRealignment($this->eventService->planRealignment($event, $change));
                foreach ($result->removedAttendees as $userId => $removed) {
                    if ($userId === $user->getId()) {
                        continue;
                    }
                    $this->seriesRescheduledEmail->send([
                        'user' => $removed['user'],
                        'event' => $event,
                        'removedDates' => $removed['dates'],
                    ]);
                }
                $this->addFlash('success', $this->translator->trans('admin_event.flash_saved_with_reschedule', [
                    '%updated%' => $syncCount,
                    '%moved%' => $result->movedCount,
                ]));
            } elseif ($form->get('allFollowing')->getData() === true) {
                $this->addFlash('success', $this->translator->trans('admin_event.flash_saved_with_followup', [
                    '%count%' => $syncCount,
                ]));
            } else {
                $this->addFlash('success', $this->translator->trans('admin_event.flash_saved'));
            }

            $this->canonicalRebuildService->refreshAfterEdit($event, $form->get('allFollowing')->getData() === true);

            return $this->redirectToRoute('app_admin_event_edit', ['id' => $event->getId()]);
        }

        if ($form->isSubmitted() && $request->request->has('reschedule_cancel')) {
            $this->entityManager->refresh($event);
        }

        return $this->renderEditPage($event, $form);
    }

    #[Route('/{id}/delete', name: 'app_admin_event_delete', methods: ['POST'])]
    public function delete(Request $request, Event $event): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::EVENT_DELETE, $event);
        $this->assertEventActionAllowed($request, 'app_admin_event_delete', $event);

        $user = $this->getAuthedUser();
        $eventId = (int) $event->getId();
        $eventName = $event->getTitle($request->getLocale());
        $result = $this->eventService->deleteWithNotices($event, $request->request->getBoolean('allFollowing'));
        $this->activityService->log(AdminEventDeleted::TYPE, $user, ['event_id' => $eventId, 'event_name' => $eventName]);
        $flashKey = $result['notices'] > 0 ? 'admin_event.flash_deleted_notified' : 'admin_event.flash_deleted';
        $this->addFlash('success', $this->translator->trans($flashKey, [
            '%count%' => $result['dates'],
            '%notices%' => $result['notices'],
        ]));

        return $this->redirectToRoute('app_admin_event');
    }

    #[Route('/{id}/cancel', name: 'app_admin_event_cancel', methods: ['POST'])]
    public function cancel(Request $request, Event $event): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::EVENT_CANCEL, $event);
        $this->assertEventActionAllowed($request, 'app_admin_event_cancel', $event);

        $user = $this->getAuthedUser();
        $rsvpCount = $event->getRsvp()->count();
        $this->eventService->cancelEvent($event);
        $this->entityActionDispatcher->dispatch(EntityAction::UpdateEvent, $event->getId());
        $this->activityService->log(AdminEventCancelled::TYPE, $user, ['event_id' => $event->getId()]);
        if ($rsvpCount > 0) {
            $this->addFlash('success', $this->translator->trans('admin_event.flash_canceled', [
                '%count%' => $rsvpCount,
            ]));
        }

        return $this->redirectToRoute('app_admin_event_edit', ['id' => $event->getId()]);
    }

    #[Route('/{id}/announce', name: 'app_admin_event_announce', methods: ['POST'])]
    public function announce(Request $request, Event $event): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::EVENT_ANNOUNCE, $event);
        $this->assertEventActionAllowed($request, 'app_admin_event_announce', $event);

        $recipients = $this->announcer->announce($event, $this->getAuthedUser(), new DateTimeImmutable());
        if ($recipients === null) {
            $this->addFlash('warning', 'admin_event.flash_announcement_unavailable');
        } else {
            $this->addFlash('success', $this->translator->trans('admin_event.flash_announced', ['%count%' => $recipients]));
        }

        return $this->redirectToRoute('app_admin_event_edit', ['id' => $event->getId()]);
    }

    #[Route('/{id}/uncancel', name: 'app_admin_event_uncancel', methods: ['POST'])]
    public function uncancel(Request $request, Event $event): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::EVENT_CANCEL, $event);
        $this->assertEventActionAllowed($request, 'app_admin_event_uncancel', $event);

        $this->eventService->uncancelEvent($event);
        $this->entityActionDispatcher->dispatch(EntityAction::UpdateEvent, $event->getId());

        return $this->redirectToRoute('app_admin_event_edit', ['id' => $event->getId()]);
    }

    #[Route('/new', name: 'app_admin_event_add', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::EVENT_CREATE);

        $event = new Event();
        $form = $this->createForm(EventType::class, $event);
        $form->remove('createdAt');
        $form->remove('image');
        $form->remove('user');
        $form->remove('status');
        $form->remove('allFollowing');
        $form->remove('featured');
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->validateSeriesName($form)) {
            $user = $this->getAuthedUser();

            $event->setCreatedAt(new DateTimeImmutable());
            $event->setPreviewImage(null);
            $event->setInitial(true);
            $event->setFeatured(false);
            $event->setUser($user);

            $seriesRule = $form->get('seriesRule')->getData();
            if ($seriesRule instanceof EventInterval) {
                $event->setSeries($this->createSeries(
                    trim((string) $form->get('seriesName')->getData()),
                    $seriesRule,
                    $this->resolveSubmittedRuleSpec($form, $seriesRule),
                ));
            }

            $venueProvider = $this->locationChoices->apply($event, (string) $form->get('location')->getData());

            $hostsData = $form->get('host')->getData();
            if (is_iterable($hostsData)) {
                foreach ($hostsData as $host) {
                    if (!$host instanceof Host) {
                        continue;
                    }

                    $event->addHost($host);
                }
            }

            $entityManager->persist($event);
            $entityManager->flush();
            if ($event->getSeries() !== null) {
                $this->tasks->runSoon(RecurringService::IDENTIFIER);
            }

            $this->activityService->log(AdminEventCreated::TYPE, $user, ['event_id' => $event->getId()]);
            $this->entityActionDispatcher->dispatch(EntityAction::CreateEvent, $event->getId());
            $this->locationChoices->commit($event, $venueProvider, $this->ballotTerms($form));

            return $this->redirectToRoute('app_admin_event_edit', ['id' => $event->getId()]);
        }

        return $this->render('admin/event/new.html.twig', [
            'active' => 'event',
            'location' => $event,
            'form' => $form,
            'adminTop' => $this->buildNewTop(),
            'recurrence' => $this->buildRecurrenceContext(null),
            'venueForm' => $this->createForm(LocationType::class),
        ]);
    }

    /**
     * @return array{
     *     selection: array{mode: string, period: string, ordinal: list<int>, weekday: list<string>, day: list<int>},
     *     controls: array{ordinal: bool, weekday: bool, weekdayMultiple: bool, day: bool, multiHint: bool, shortMonthHint: bool, periods: list<string>}
     * }
     */
    private function recurrenceStatePayload(RecurrenceBuilderState $state): array
    {
        return [
            'selection' => [
                'mode' => $state->mode->value,
                'period' => $state->period->value,
                'ordinal' => array_map(static fn(RecurrenceOrdinal $case): int => $case->value, $state->ordinals),
                'weekday' => array_map(static fn(Weekday $case): string => $case->value, $state->weekdays),
                'day' => $state->daysOfMonth,
            ],
            'controls' => [
                'ordinal' => $state->showsOrdinal(),
                'weekday' => $state->showsWeekday(),
                'weekdayMultiple' => $state->allowsSeveralWeekdays(),
                'day' => $state->showsDayOfMonth(),
                'multiHint' => $state->allowsSeveralEntries(),
                'shortMonthHint' => $state->warnsAboutShortMonths(),
                'periods' => array_map(static fn(RecurrencePeriod $case): string => $case->value, $state->periods),
            ],
        ];
    }

    private function matchesFilters(Event $e, DateTimeImmutable $now, string $time, ?int $typeFilter, string $scheduleFilter): bool
    {
        if (!$this->matchesTime($e, $now, $time)) {
            return false;
        }
        if ($typeFilter !== null && $e->getType()?->value !== $typeFilter) {
            return false;
        }
        if ($scheduleFilter === 'onetime' && $e->getSeries() !== null) {
            return false;
        }
        if ($scheduleFilter === 'series' && $e->getSeries() === null) {
            return false;
        }

        return true;
    }

    private function matchesTime(Event $e, DateTimeImmutable $now, string $time): bool
    {
        if ($time === self::TIME_ALL) {
            return true;
        }
        if ($time === self::TIME_PAST) {
            return $e->isOverAt($now);
        }
        if ($e->isOverAt($now)) {
            return false;
        }
        $window = self::UPCOMING_WINDOWS[$time] ?? null;

        return $window === null || $e->getStart() <= $now->modify($window);
    }

    /**
     * @return list<string>
     */
    private function timeOptions(): array
    {
        return [...array_keys(self::UPCOMING_WINDOWS), self::TIME_PAST, self::TIME_ALL];
    }

    /**
     * @return array<string, int|string|bool> URL params preserving every active filter except $exclude.
     */
    private function preserveFiltersExcept(string $exclude, string $time, ?int $typeFilter, string $scheduleFilter): array
    {
        $p = [];
        if ($exclude !== 'time' && $time !== self::DEFAULT_TIME) {
            $p['time'] = $time;
        }
        if ($exclude !== 'type' && $typeFilter !== null) {
            $p['type'] = $typeFilter;
        }
        if ($exclude !== 'schedule' && $scheduleFilter !== 'all') {
            $p['schedule'] = $scheduleFilter;
        }

        return $p;
    }

    /**
     * @param array<Event> $allEvents
     */
    private function buildTimeDropdown(array $allEvents, DateTimeImmutable $now, string $time, ?int $typeFilter, string $scheduleFilter): AdminTopActionDropdown
    {
        $options = [];
        $activeLabel = '';
        foreach ($this->timeOptions() as $value) {
            $params = $this->preserveFiltersExcept('time', $time, $typeFilter, $scheduleFilter);
            if ($value !== self::DEFAULT_TIME) {
                $params['time'] = $value;
            }
            $label = $this->translator->trans('admin_event.time_filter_' . $value);
            $isActive = $time === $value;
            if ($isActive) {
                $activeLabel = $label;
            }
            $count = $value === self::TIME_ALL
                ? null
                : count(array_filter($allEvents, fn(Event $e) => $this->matchesFilters($e, $now, $value, $typeFilter, $scheduleFilter)));
            $options[] = new AdminTopActionDropdownOption(
                label: $label,
                target: $this->generateUrl('app_admin_event', $params),
                isActive: $isActive,
                count: $count,
            );
        }

        return new AdminTopActionDropdown(
            label: sprintf('%s %s', $this->translator->trans('admin_event.time_filter_label'), $activeLabel),
            options: $options,
            icon: 'clock',
        );
    }

    /**
     * @param array<Event> $allEvents
     */
    private function buildTypeDropdown(array $allEvents, DateTimeImmutable $now, string $time, ?int $typeFilter, string $scheduleFilter): AdminTopActionDropdown
    {
        $countAll = count(array_filter($allEvents, fn(Event $e) => $this->matchesFilters($e, $now, $time, null, $scheduleFilter)));

        $options = [
            new AdminTopActionDropdownOption(
                label: $this->translator->trans('admin_event.filter_type_any'),
                target: $this->generateUrl('app_admin_event', $this->preserveFiltersExcept('type', $time, $typeFilter, $scheduleFilter)),
                isActive: $typeFilter === null,
                count: $countAll,
            ),
        ];

        $activeLabel = $this->translator->trans('admin_event.filter_type_any');
        foreach (EventTypeEnum::cases() as $case) {
            $count = count(array_filter($allEvents, fn(Event $e) => $this->matchesFilters($e, $now, $time, $case->value, $scheduleFilter)));
            $params = $this->preserveFiltersExcept('type', $time, $typeFilter, $scheduleFilter);
            $params['type'] = $case->value;
            $label = $this->translator->trans('admin_event.filter_type_' . strtolower($case->name));
            $isActive = $typeFilter === $case->value;
            if ($isActive) {
                $activeLabel = $label;
            }
            $options[] = new AdminTopActionDropdownOption(
                label: $label,
                target: $this->generateUrl('app_admin_event', $params),
                isActive: $isActive,
                count: $count,
            );
        }

        return new AdminTopActionDropdown(
            label: sprintf('%s %s', $this->translator->trans('admin_event.filter_type_label'), $activeLabel),
            options: $options,
            icon: 'tag',
        );
    }

    /**
     * @param array<Event> $allEvents
     */
    private function buildScheduleDropdown(
        array $allEvents,
        DateTimeImmutable $now,
        string $time,
        ?int $typeFilter,
        string $scheduleFilter,
    ): AdminTopActionDropdown {
        $values = ['all', 'onetime', 'series'];
        $options = [];
        $activeLabel = '';
        foreach ($values as $value) {
            $count = count(array_filter($allEvents, fn(Event $e) => $this->matchesFilters($e, $now, $time, $typeFilter, $value)));
            $params = $this->preserveFiltersExcept('schedule', $time, $typeFilter, $scheduleFilter);
            if ($value !== 'all') {
                $params['schedule'] = $value;
            }
            $label = $this->translator->trans('admin_event.filter_schedule_' . $value);
            $isActive = $scheduleFilter === $value;
            if ($isActive) {
                $activeLabel = $label;
            }
            $options[] = new AdminTopActionDropdownOption(
                label: $label,
                target: $this->generateUrl('app_admin_event', $params),
                isActive: $isActive,
                count: $count,
            );
        }

        return new AdminTopActionDropdown(
            label: sprintf('%s %s', $this->translator->trans('admin_event.filter_schedule_label'), $activeLabel),
            options: $options,
            icon: 'calendar',
        );
    }

    private function pendingVenueBallot(Event $event): ?BallotView
    {
        $provider = $this->locationChoices->providerFor($event, BallotLocationChoice::VALUE);

        return $provider instanceof BallotLocationChoice ? $provider->pendingDecisionFor($event) : null;
    }

    private function renderEditPage(Event $event, FormInterface $form): Response
    {
        return $this->render('admin/event/edit.html.twig', [
            'active' => 'event',
            'event' => $event,
            'form' => $form,
            'adminTop' => new AdminTop(actions: [
                new AdminTopActionButton(
                    label: $this->translator->trans('global.button_view'),
                    target: $this->generateUrl('app_event_details', ['id' => $event->getId()]),
                    icon: 'eye',
                    newTab: true,
                ),
                new AdminTopActionButton(
                    label: $this->translator->trans('global.button_back'),
                    target: $this->generateUrl('app_admin_event'),
                    icon: 'arrow-left',
                ),
            ]),
            'recurrence' => $this->buildRecurrenceContext($event),
            'venueForm' => $this->createForm(LocationType::class),
            'pendingVenueBallot' => $this->pendingVenueBallot($event),
            'deletion' => $this->eventService->deletionOutlook($event),
            'announcement' => $this->announcementOutlook($event),
        ]);
    }

    /** @return array{state: EventAnnouncementState, recipients: int} */
    private function announcementOutlook(Event $event): array
    {
        $state = $this->announcer->state($event, new DateTimeImmutable());
        $mayAnnounce = $state === EventAnnouncementState::Open && $this->isGranted(PermissionAttribute::EVENT_ANNOUNCE, $event);

        return [
            'state' => $state,
            'recipients' => $mayAnnounce ? $this->announcer->countRecipients($event, $this->getAuthedUser()) : 0,
        ];
    }

    /**
     * @return array{
     *     selection: array{mode: string, period: string, ordinal: list<int>, weekday: list<string>, day: list<int>},
     *     controls: array{ordinal: bool, weekday: bool, weekdayMultiple: bool, day: bool, multiHint: bool, shortMonthHint: bool, periods: list<string>},
     *     summary: string,
     *     currentRule: ?EventInterval,
     *     currentRuleSpec: ?string,
     *     anchor: DateTimeImmutable,
     *     customValue: int,
     *     ordinals: list<array{value: int, label: string}>,
     *     weekdays: list<array{value: string, label: string}>,
     *     periods: list<array{value: string, label: string}>
     * }
     */
    private function buildRecurrenceContext(?Event $event): array
    {
        $series = $event?->getSeries();
        $anchor = $event?->getStart() ?? new DateTimeImmutable();
        $currentPattern = $series !== null ? $this->recurrenceResolver->resolve($series->getRule(), $series->getRuleSpec(), $anchor) : null;
        $isCustom = $series?->getRule() === EventInterval::Custom;
        $dayRulePeriods = array_values(array_filter(RecurrencePeriod::cases(), static fn(RecurrencePeriod $case): bool => $case->carriesDayRule()));

        $state = $this->recurrenceBuilderStateResolver->resolve(
            mode: RecurrenceMode::Weekday,
            period: RecurrencePeriod::Month,
            ordinals: [],
            weekdays: [],
            daysOfMonth: [],
            fallbackWeekday: Weekday::fromDate($anchor),
        );

        return (
            $this->recurrenceStatePayload($state)
            + [
                'summary' => $isCustom && $currentPattern !== null ? $this->recurrenceDescriber->describe($currentPattern) : '',
                'currentRule' => $series?->getRule(),
                'currentRuleSpec' => $series?->getRuleSpec(),
                'anchor' => $anchor,
                'customValue' => EventInterval::Custom->value,
                'ordinals' => array_map(fn(RecurrenceOrdinal $case): array => [
                    'value' => $case->value,
                    'label' => $this->translator->trans($case->label()),
                ], RecurrenceOrdinal::cases()),
                'weekdays' => array_map(fn(Weekday $case): array => [
                    'value' => $case->value,
                    'label' => $this->recurrenceDescriber->weekdayName($case),
                ], Weekday::cases()),
                'periods' => array_map(fn(RecurrencePeriod $case): array => [
                    'value' => $case->value,
                    'label' => $this->translator->trans($case->label()),
                ], $dayRulePeriods),
            ]
        );
    }

    private function assertEventActionAllowed(Request $request, string $tokenId, Event $event): void
    {
        if (!$this->isCsrfTokenValid($tokenId . $event->getId(), (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }

        if (!$this->eventFilterService->isEventAccessible($event->getId())) {
            throw $this->createAccessDeniedException('This event is not accessible in the current context');
        }
    }

    private function buildNewTop(): AdminTop
    {
        $title = htmlspecialchars($this->translator->trans('admin_event.page_title_new'));

        return new AdminTop(info: [
            new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $title)),
            new AdminTopInfoText($this->translator->trans('admin_event.help_new')),
        ], actions: [
            new AdminTopActionButton(label: $this->translator->trans('global.button_back'), target: $this->generateUrl('app_admin_event'), icon: 'arrow-left'),
        ]);
    }

    private function validateSeriesName(FormInterface $form): bool
    {
        if (!$form->get('seriesRule')->getData() instanceof EventInterval) {
            return true;
        }
        if (trim((string) $form->get('seriesName')->getData()) !== '') {
            return true;
        }
        $form->get('seriesName')->addError(new FormError($this->translator->trans('admin_event.validator_series_name_required', [], 'validators')));

        return false;
    }

    private function resolveSubmittedRuleSpec(FormInterface $form, ?EventInterval $rule): ?string
    {
        if (EventInterval::Custom !== $rule) {
            return null;
        }

        $submitted = trim((string) $form->get('customRuleSpec')->getData());

        return '' === $submitted ? null : $submitted;
    }

    /**
     * @return array<string, mixed>
     */
    private function ballotTerms(FormInterface $form): array
    {
        $terms = $form->has('ballotTerms') ? $form->get('ballotTerms')->getData() : null;

        return is_array($terms) ? $terms : [];
    }

    private function createSeries(string $name, EventInterval $rule, ?string $ruleSpec = null): EventSeries
    {
        $series = new EventSeries();
        $series->setName($name);
        $series->setRule($rule);
        $series->setRuleSpec($ruleSpec);
        $series->setCreatedAt(new DateTimeImmutable());
        $this->entityManager->persist($series);

        return $series;
    }

    private function getAuthedUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw new AuthenticationCredentialsNotFoundException('Should never happen, see: config/packages/security.yaml');
        }

        return $user;
    }
}
