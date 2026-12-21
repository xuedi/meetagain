<?php declare(strict_types=1);

namespace App\Controller;

use App\Entity\Event;
use App\Exception\Event\RsvpRefusedException;
use App\Filter\Event\EventFilterService;
use App\Form\CityType;
use App\Form\ProfileType;
use App\Service\Event\EventService;
use App\Service\Event\RsvpService;
use App\Service\Member\BlockingService;
use App\Service\Member\FriendshipService;
use App\Service\Member\MessageService;
use App\Service\Member\ProfileService;
use Module\Geo\Contract\DirectoryInterface;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/profile')]
#[IsGranted('ROLE_USER')]
final class ProfileController extends AbstractController
{
    public const string ROUTE_PROFILE = 'app_profile';

    public function __construct(
        private readonly EventService $eventService,
        private readonly MessageService $messageService,
        private readonly FriendshipService $friendshipService,
        private readonly BlockingService $blockingService,
        private readonly EventFilterService $eventFilterService,
        private readonly ProfileService $profileService,
        private readonly DirectoryInterface $directory,
    ) {}

    #[Route('/', name: self::ROUTE_PROFILE)]
    public function index(Request $request): Response
    {
        $response = $this->getResponse();
        $user = $this->getAuthedUser();

        $form = $this->createForm(ProfileType::class, $this->getAuthedUser());
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->profileService->update(
                $user,
                (string) $form->get('name')->getData(),
                $form->get('bio')->getData(),
                (string) $form->get('languages')->getData(),
                (bool) $form->get('public')->getData(),
            );
            $this->addFlash('action', 'profile-form-success');

            return $this->redirectToRoute('app_profile');
        }

        $filterResult = $this->eventFilterService->getEventIdFilterForUserProfile($user);
        $eventIds = $filterResult->getEventIds();

        return $this->render(
            'profile/index.html.twig',
            [
                'lastLogin' => $request->getSession()->get('lastLogin', null),
                'messageCount' => $this->messageService->getMessageCount($user),
                'socialCounts' => $this->friendshipService->getSocialCounts($user),
                'blockedCount' => count($this->blockingService->getBlockedUsers($user)),
                'user' => $this->getAuthedUser(),
                'upcoming' => $this->eventService->getUpcomingEvents(10, $eventIds),
                'past' => $this->eventService->getPastAttendedEvents($user, 20, $eventIds),
                'form' => $form,
                'location' => $this->locationLabel($user->getCityId(), $request->getLocale()),
                'hasCities' => $this->directory->hasCities(),
            ],
            $response,
        );
    }

    #[Route('/location', name: 'app_profile_location', methods: ['GET', 'POST'])]
    public function location(Request $request): Response
    {
        if (!$this->directory->hasCities()) {
            throw $this->createNotFoundException();
        }

        $user = $this->getAuthedUser();
        $form = $this->locationForm($user->getCityId(), $this->profileService->asksForLocation($user));
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($this->isClicked($form, 'skip')) {
                $this->profileService->relocate($user, null);
                $this->addFlash('success', 'profile.location_flash_skipped');

                return $this->redirectToRoute(self::ROUTE_PROFILE);
            }

            $cityId = $this->isClicked($form, 'remove') ? null : $form->get('cityId')->getData();
            $this->profileService->relocate($user, $cityId);
            $this->addFlash('action', 'profile-location-success');

            return $this->redirectToRoute(self::ROUTE_PROFILE);
        }

        return $this->render('profile/location.html.twig', [
            'locationForm' => $form,
        ]);
    }

    private function locationForm(?int $cityId, bool $skippable): FormInterface
    {
        $builder = $this->container
            ->get('form.factory')
            ->createNamedBuilder('profile_location', FormType::class, null, [
                'action' => $this->generateUrl('app_profile_location'),
            ])
            ->add('cityId', CityType::class, [
                'data' => $cityId,
                'required' => true,
            ])
            ->add('apply', SubmitType::class, ['label' => 'profile.location_button_apply']);
        if ($cityId !== null) {
            $builder->add('remove', SubmitType::class, [
                'label' => 'profile.location_button_remove',
                'validation_groups' => false,
            ]);
        }
        if ($skippable) {
            $builder->add('skip', SubmitType::class, [
                'label' => 'profile.location_button_skip',
                'validation_groups' => false,
            ]);
        }

        return $builder->getForm();
    }

    private function isClicked(FormInterface $form, string $button): bool
    {
        $clickable = $form->has($button) ? $form->get($button) : null;

        return $clickable instanceof ClickableInterface && $clickable->isClicked();
    }

    private function locationLabel(?int $cityId, string $locale): ?string
    {
        $city = $cityId === null ? null : $this->directory->findCity($cityId, $locale);

        return $city === null ? null : $city->name . ', ' . $city->countryName;
    }

    #[Route('/toggleRsvp/{event}/', name: 'app_profile_toggle_rsvp', methods: ['POST'])]
    public function toggleRsvp(Request $request, Event $event, RsvpService $rsvpService): Response
    {
        if (!$this->isCsrfTokenValid('app_profile_toggle_rsvp' . $event->getId(), (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }

        try {
            $status = $rsvpService->toggle($event, $this->getAuthedUser());
        } catch (RsvpRefusedException $refused) { // does reload page for flashMessage to trigger
            $this->addFlash($refused->reason->flashLevel(), $refused->reason->flashKey());

            return new Response('', Response::HTTP_LOCKED);
        }

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['newStatus' => $status]);
        }

        return $this->redirectToRoute('app_profile');
    }
}
