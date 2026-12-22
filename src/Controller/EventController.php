<?php declare(strict_types=1);

namespace App\Controller;

use App\Activity\ActivityService;
use App\Activity\Messages\AdminEventEdited;
use App\Contribution\EventSection;
use App\Contribution\Registry as ContributionRegistry;
use App\Entity\Event;
use App\Entity\RsvpGuest;
use App\Entity\User;
use App\Enum\EventRsvpFilter;
use App\Enum\EventSortFilter;
use App\Enum\EventTileLocation;
use App\Enum\EventTimeFilter;
use App\Enum\EventType;
use App\Enum\RsvpRefusal;
use App\Event\AdminEntry;
use App\Event\AdminEntryProviderInterface;
use App\Event\ListIndexing;
use App\Exception\Event\RsvpRefusedException;
use App\FeaturedEventProviderInterface;
use App\Filter\Admin\Event\AdminEventListFilterService;
use App\Filter\Event\DetailVisibility;
use App\Filter\Event\DirectEditFilterInterface;
use App\Filter\Event\EventFilterService;
use App\Form\EventFilterType;
use App\Form\EventGeoFilterContributor;
use App\Item\AttachControlBuilder;
use App\Publisher\EventList\EmptyStateProviderInterface;
use App\Publisher\PageHeading\PageHeadingProviderInterface;
use App\Security\OpenWhileRestricted;
use App\Security\Permission\Attribute\PermissionAttribute;
use App\Service\Config\SiteNameResolver;
use App\Service\Event\CalendarFeedService;
use App\Service\Event\EventService;
use App\Service\Event\RsvpService;
use App\Service\Seo\BreadcrumbBuilder;
use App\Service\Seo\CanonicalUrlService;
use App\Service\Seo\EventSchemaService;
use Doctrine\ORM\EntityManagerInterface;
use Module\Proposal\Contract\Suggestion\SuggestionInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

final class EventController extends AbstractController
{
    public const string ROUTE_EVENT = 'app_event';
    public const string ROUTE_FEATURED = 'app_event_featured';
    public const string ROUTE_CALENDAR_FEED = 'app_event_calendar_feed';
    public const string ROUTE_CALENDAR_EVENT = 'app_event_calendar_download';

    private const int CALENDAR_MAX_AGE = 3600;

    public function __construct(
        private readonly ActivityService $activityService,
        private readonly EventService $eventService,
        private readonly CalendarFeedService $calendarFeedService,
        private readonly EventFilterService $eventFilterService,
        private readonly EventSchemaService $eventSchemaService,
        private readonly CanonicalUrlService $canonicalUrlService,
        private readonly AttachControlBuilder $itemAttachControlBuilder,
        private readonly BreadcrumbBuilder $breadcrumbBuilder,
        private readonly EventGeoFilterContributor $geoFilter,
        private readonly AdminEventListFilterService $adminEventFilterService,
        private readonly ContributionRegistry $contributionRegistry,
        private readonly SuggestionInterface $suggestions,
        private readonly SiteNameResolver $siteNameResolver,
        private readonly TranslatorInterface $translator,
        private readonly ListIndexing $listIndexing,
        #[AutowireIterator(FeaturedEventProviderInterface::class)]
        private readonly iterable $featuredEventProviders = [],
        #[AutowireIterator(AdminEntryProviderInterface::class)]
        private readonly iterable $adminEntryProviders = [],
        #[AutowireIterator(DirectEditFilterInterface::class)]
        private readonly iterable $directEditFilters = [],
        #[AutowireIterator(PageHeadingProviderInterface::class)]
        private readonly iterable $pageHeadingProviders = [],
        #[AutowireIterator(EmptyStateProviderInterface::class)]
        private readonly iterable $emptyStateProviders = [],
    ) {}

    #[Route('/events', name: self::ROUTE_EVENT)]
    #[OpenWhileRestricted]
    public function index(Request $request): Response
    {
        $response = $this->getResponse();
        $form = $this->createForm(EventFilterType::class);
        $form->handleRequest($request);

        $data = $form->getData() ?? [];
        $time = $data['time'] ?? EventTimeFilter::Future;
        $sort = $data['sort'] ?? EventSortFilter::OldToNew;
        $type = $data['type'] ?? EventType::All;
        $rsvp = $data['rsvp'] ?? EventRsvpFilter::All;

        $filterResult = $this->eventFilterService->getEventIdFilter();
        $allowedEventIds = $filterResult->getEventIds();
        $locale = $request->getLocale();

        $cityIds = $this->geoFilter->cityIds($request->query->getString('country'), $request->query->getString('city'));
        $structuredList = $this->eventService->getFilteredList($time, $sort, $type, $rsvp, $this->getUser(), $allowedEventIds, $locale, $cityIds);
        $eventGroups = array_column($structuredList, 'events');
        $listedEvents = array_merge(...$eventGroups);
        $heading = $time === EventTimeFilter::Future ? $this->pageHeading('events', $time->headingKey()) : $this->translator->trans($time->headingKey());

        return $this->render(
            'events/index.html.twig',
            [
                'structuredList' => $structuredList,
                'filter' => $form,
                'time' => $time,
                'heading' => $heading,
                'titlePlace' => $this->siteNameResolver->resolvePlace($locale),
                'hasFeatured' => $this->getFeaturedEvents($allowedEventIds, $locale) !== [],
                'editLinks' => $this->editLinks($listedEvents),
                'newEventLink' => $this->newEventLink(),
                'showEventMap' => $this->geoFilter->isMapShown(),
                'emptyState' => $listedEvents === [] ? $this->emptyState($request) : null,
            ],
            $response,
        );
    }

    #[Route('/event/{id}', name: 'app_event_details', requirements: ['id' => '\d+'])]
    public function details(Request $request, int $id, DetailVisibility $detailVisibility): Response
    {
        if (!$this->eventFilterService->isEventAccessible($id)) {
            throw $this->createNotFoundException();
        }

        $response = $this->getResponse();
        $event = $this->eventService->findOneForDetails($id);
        if (!$event instanceof Event || !$this->isGranted(PermissionAttribute::EVENT_VIEW, $event)) {
            throw $this->createNotFoundException();
        }

        if ($event->findTranslation($request->getLocale()) === null) {
            return $this->redirectToRoute(self::ROUTE_EVENT);
        }

        $canonicalUrl = $this->canonicalUrlService->getCanonicalUrl($request);
        $locale = $request->getLocale();
        $upcomingSiblings = $this->eventSchemaService->findUpcomingSiblings($event, $locale);
        $detailsVisible = $detailVisibility->isVisible($event);

        $attachControl = $detailsVisible && $this->isGranted('ROLE_ORGANIZER') ? $this->itemAttachControlBuilder->build($id) : null;

        return $this->render(
            'events/details.html.twig',
            [
                'detailsVisible' => $detailsVisible,
                'itemCells' => $detailsVisible ? $this->eventService->getRenderedItemCells($id) : [],
                'itemHeadingKey' => $this->eventService->getItemHeadingKey($id, $attachControl),
                'attachControl' => $attachControl,
                'pluginTiles' => $id ? $this->eventService->getPluginEventTiles($id, EventTileLocation::Sidebar) : [],
                'pluginCenterTiles' => $id ? $this->eventService->getPluginEventTiles($id, EventTileLocation::Center) : [],
                'pluginBottomSidebarTiles' => $id ? $this->eventService->getPluginEventTiles($id, EventTileLocation::BottomSidebar) : [],
                'pluginImageBox' => $this->eventService->getPluginImageBox($id),
                'event' => $event,
                'onlineUrl' => $detailsVisible && $this->isGranted('ROLE_USER') ? $event->getOnlineUrl() : null,
                'json_ld' => $this->eventSchemaService->buildSchema($event, $canonicalUrl, $locale),
                'json_ld_siblings' => $detailsVisible ? $this->eventSchemaService->buildSiblingSchemas($upcomingSiblings, $locale) : [],
                'upcomingSiblings' => $upcomingSiblings,
                'breadcrumbs' => $this->breadcrumbBuilder->build(self::ROUTE_EVENT, 'chrome.menu_events', $event->getTitle($locale)),
                'canEditExternalRsvp' => $this->isGranted(PermissionAttribute::EVENT_UPDATE, $event),
                'editLink' => $this->editLinks([$event])[$id] ?? null,
            ],
            $response,
        );
    }

    #[Route('/events.ics', name: self::ROUTE_CALENDAR_FEED, methods: ['GET'])]
    public function calendarFeed(Request $request): Response
    {
        $body = $this->calendarFeedService->renderFeed($request->getHost(), $request->getLocale(), $this->getUser() === null);

        $response = new Response($body, Response::HTTP_OK, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'inline; filename="events.ics"',
        ]);
        $response->setPublic();
        $response->setMaxAge(self::CALENDAR_MAX_AGE);
        $response->setEtag(hash('xxh128', $body));
        $response->isNotModified($request);

        return $response;
    }

    #[Route('/event/{id}.ics', name: self::ROUTE_CALENDAR_EVENT, requirements: ['id' => '\d+'], methods: ['GET'])]
    public function calendarEvent(Request $request, int $id, DetailVisibility $detailVisibility): Response
    {
        if (!$this->eventFilterService->isEventAccessible($id)) {
            throw $this->createNotFoundException();
        }

        $event = $this->eventService->findOneForDetails($id);
        if (!$event instanceof Event || !$this->isGranted(PermissionAttribute::EVENT_VIEW, $event)) {
            throw $this->createNotFoundException();
        }

        $body = $this->calendarFeedService->renderEvent($event, $request->getHost(), $request->getLocale(), $detailVisibility->isVisible($event));
        if ($body === null) {
            throw $this->createNotFoundException();
        }

        return new Response($body, Response::HTTP_OK, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => sprintf('attachment; filename="event-%d.ics"', $id),
        ]);
    }

    #[Route('/event/featured/', name: self::ROUTE_FEATURED)]
    public function featured(Request $request): Response
    {
        $response = $this->getResponse();

        $filterResult = $this->eventFilterService->getEventIdFilter();
        $allowedEventIds = $filterResult->getEventIds();
        $locale = $request->getLocale();

        return $this->render(
            'events/featured.html.twig',
            [
                'heading' => $this->pageHeading('featured_events', 'events.featured_heading'),
                'featured' => $this->getFeaturedEvents($allowedEventIds, $locale),
                'last' => $this->eventService->getPastEvents(3, $allowedEventIds, $locale),
            ],
            $response,
        );
    }

    #[Route('/event/toggleRsvp/{event}/', name: 'app_event_toggle_rsvp', methods: ['POST'])]
    #[OpenWhileRestricted]
    #[IsGranted('ROLE_USER')]
    public function toggleRsvp(Request $request, Event $event, RsvpService $rsvpService): Response
    {
        if (!$this->isCsrfTokenValid('app_event_toggle_rsvp' . $event->getId(), (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }

        try {
            $rsvpService->toggle($event, $this->getAuthedUser());
        } catch (RsvpRefusedException $refused) {
            $this->addFlash($refused->reason->flashLevel(), $refused->reason->flashKey());
        }

        return $this->redirectToRoute('app_event_details', ['id' => $event->getId()]);
    }

    #[Route('/event/rsvpGuests/{event}/{direction}/', name: 'app_event_rsvp_guests', requirements: ['direction' => 'add|remove'], methods: ['POST'])]
    #[OpenWhileRestricted]
    #[IsGranted('ROLE_USER')]
    public function rsvpGuests(Request $request, Event $event, string $direction, RsvpService $rsvpService): Response
    {
        if (!$this->isCsrfTokenValid('app_event_rsvp_guests' . $event->getId(), (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }

        try {
            $count = $rsvpService->changeGuests($event, $this->getAuthedUser(), $direction);
        } catch (RsvpRefusedException $refused) {
            if ($request->isXmlHttpRequest()) {
                $status = in_array($refused->reason, [RsvpRefusal::Inaccessible, RsvpRefusal::NotAllowed], true)
                    ? Response::HTTP_FORBIDDEN
                    : Response::HTTP_CONFLICT;

                return new JsonResponse(['error' => $refused->reason->errorCode()], $status);
            }
            $this->addFlash($refused->reason->flashLevel(), $refused->reason->flashKey());

            return $this->redirectToRoute('app_event_details', ['id' => $event->getId()]);
        }

        $capped = $direction === 'add' && $count === RsvpGuest::MAX_GUESTS;
        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['count' => $count, 'capped' => $capped]);
        }
        if ($capped) {
            $this->addFlash('warning', 'events.flash_rsvp_guests_limit');
        }

        return $this->redirectToRoute('app_event_details', ['id' => $event->getId()]);
    }

    #[Route('/event/externalRsvp/{event}/', name: 'app_event_external_rsvp', methods: ['POST'])]
    #[OpenWhileRestricted]
    #[IsGranted('ROLE_ORGANIZER')]
    public function externalRsvp(Request $request, Event $event, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('app_event_external_rsvp' . $event->getId(), (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
        $this->denyAccessUnlessGranted(PermissionAttribute::EVENT_UPDATE, $event);
        if (!$this->eventFilterService->isEventAccessible($event->getId())) {
            throw $this->createNotFoundException();
        }

        $submitted = trim((string) $request->request->get('external_rsvp'));
        if (preg_match('/^\d+$/', $submitted) !== 1 || (int) $submitted > Event::MAX_EXTERNAL_RSVP) {
            $this->addFlash('error', 'events.flash_external_rsvp_invalid');

            return $this->redirectToRoute('app_event_details', ['id' => $event->getId()]);
        }

        $event->setExternalRsvp((int) $submitted);
        $em->persist($event);
        $em->flush();

        $this->activityService->log(AdminEventEdited::TYPE, $this->getAuthedUser(), ['event_id' => $event->getId()]);

        return $this->redirectToRoute('app_event_details', ['id' => $event->getId()]);
    }

    /**
     * @return array{html: ?string, filtered: bool}
     */
    private function emptyState(Request $request): array
    {
        $locale = $request->getLocale();
        $hasNoUpcomingEvent = $this->listIndexing->isCleanList($request) && !$this->listIndexing->isIndexed($locale);
        if (!$hasNoUpcomingEvent) {
            return ['html' => null, 'filtered' => true];
        }

        $html = null;
        foreach ($this->emptyStateProviders as $provider) {
            $html = $provider->getEmptyStateHtml($locale);
            if ($html !== null) {
                break;
            }
        }

        return ['html' => $html, 'filtered' => false];
    }

    private function pageHeading(string $context, string $fallbackKey): string
    {
        foreach ($this->pageHeadingProviders as $provider) {
            $value = $provider->getPageHeading($context);
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return $this->translator->trans($fallbackKey);
    }

    /**
     * @param array<int>|null $allowedEventIds
     * @return array<Event>
     */
    private function getFeaturedEvents(?array $allowedEventIds, string $locale): array
    {
        $provided = $this->getProvidedFeaturedEvents();
        if ($provided === null) {
            return $this->eventService->findFeatured($allowedEventIds, $locale);
        }

        return $this->eventService->keepTranslatedIn($provided, $locale);
    }

    /**
     * @return array<Event>|null
     */
    private function getProvidedFeaturedEvents(): ?array
    {
        $providers = iterator_to_array($this->featuredEventProviders);

        usort($providers, static fn(FeaturedEventProviderInterface $a, FeaturedEventProviderInterface $b): int => $b->getPriority() <=> $a->getPriority());

        foreach ($providers as $provider) {
            if (!$provider->shouldProvide()) {
                continue;
            }

            return $provider->getFeaturedEvents();
        }

        return null;
    }

    /**
     * @param array<mixed> $events
     *
     * @return array<int, array{url: string, admin: bool, entry?: AdminEntry}>
     */
    private function editLinks(array $events): array
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return [];
        }

        $links = [];
        foreach ($events as $event) {
            if (!$event instanceof Event) {
                continue;
            }
            $id = (int) $event->getId();
            $direct = $this->allowsDirectEdit($event, $user);
            if ($direct && $this->isGranted(PermissionAttribute::EVENT_UPDATE, $event) && $this->adminEventFilterService->isEventAccessible($id)) {
                $links[$id] = ['url' => $this->generateUrl('app_admin_event_edit', ['id' => $id]), 'admin' => true];
            } elseif ($direct && ($entry = $this->adminEntry($id)) !== null) {
                $links[$id] = ['url' => $entry->action, 'admin' => true, 'entry' => $entry];
            } elseif ($this->contributionRegistry->mayTouch(EventSection::TYPE, $user, $id)) {
                $links[$id] = ['url' => $this->generateUrl(EventSuggestController::ROUTE, ['id' => $id]), 'admin' => false];
            }
        }

        return $links;
    }

    private function allowsDirectEdit(Event $event, User $user): bool
    {
        foreach ($this->directEditFilters as $filter) {
            if (!$filter->allowsDirectEdit($event, $user)) {
                return false;
            }
        }

        return true;
    }

    private function adminEntry(int $eventId): ?AdminEntry
    {
        foreach ($this->adminEntryProviders as $provider) {
            $entry = $provider->entryFor($eventId, 'app_admin_event_edit', ['id' => $eventId]);
            if ($entry !== null) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * @return array{url: string, admin: bool}|null
     */
    private function newEventLink(): ?array
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return null;
        }
        if ($this->isGranted(PermissionAttribute::EVENT_CREATE)) {
            return ['url' => $this->generateUrl('app_admin_event_add'), 'admin' => true];
        }
        if ($this->suggestions->providerFor(EventSection::TYPE)?->canPropose((int) $user->getId()) === true) {
            return ['url' => $this->generateUrl('app_contribution_suggest', ['type' => EventSection::TYPE]), 'admin' => false];
        }

        return null;
    }
}
