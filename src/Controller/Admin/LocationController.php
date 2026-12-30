<?php declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\Navigation\AdminLink;
use App\Admin\Navigation\AdminNavigationConfig;
use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Entity\Location;
use App\Entity\User;
use App\EntityActionDispatcher;
use App\Enum\EntityAction;
use App\Filter\Admin\Location\AdminLocationListFilterService;
use App\Form\LocationType;
use App\Item\Location\AddressFormatter;
use App\Item\Location\ChangeTarget;
use App\Item\Location\ValueKeeper;
use App\Repository\LocationRepository;
use App\Security\Permission\Attribute\PermissionAttribute;
use App\Service\Event\EventService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Module\Proposal\Contract\Change\ChangeInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/locations')]
#[IsGranted('ROLE_ORGANIZER')]
final class LocationController extends AbstractController implements AdminNavigationInterface
{
    public function __construct(
        private readonly LocationRepository $repo,
        private readonly EventService $eventService,
        private readonly EntityActionDispatcher $entityActionDispatcher,
        private readonly AdminLocationListFilterService $locationFilterService,
        private readonly ChangeInterface $changeProposalService,
        private readonly ValueKeeper $valueKeeper,
        private readonly TranslatorInterface $translator,
        private readonly AddressFormatter $addresses,
    ) {}

    public function getAdminNavigation(): ?AdminNavigationConfig
    {
        return new AdminNavigationConfig(
            section: 'admin_shell.section_content',
            links: [
                new AdminLink(label: 'admin_shell.menu_location', route: 'app_admin_location', active: 'location', role: 'ROLE_ORGANIZER'),
            ],
            sectionPriority: 50,
        );
    }

    #[Route('', name: 'app_admin_location')]
    public function list(Request $request): Response
    {
        $filterResult = $this->locationFilterService->getLocationIdFilter();
        $locations = $this->repo->findAllForAdmin($filterResult->getLocationIds());
        $this->addresses->prime(array_map(static fn(Location $location): ?int => $location->getCityId(), $locations), $request->getLocale());

        $adminTop = new AdminTop(info: [
            new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', count($locations), $this->translator->trans('admin_location.summary_total'))),
        ], actions: [
            new AdminTopActionButton(
                label: $this->translator->trans('admin_location.page_title_create'),
                target: $this->generateUrl('app_admin_location_add'),
                icon: 'plus',
            ),
        ]);

        return $this->render('admin/location/list.html.twig', [
            'active' => 'location',
            'locations' => $locations,
            'adminTop' => $adminTop,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_admin_location_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Location $location, EntityManagerInterface $entityManager, #[CurrentUser] User $user): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::LOCATION_UPDATE, $location);

        if (!$this->locationFilterService->isLocationAccessible($location->getId())) {
            throw $this->createNotFoundException('Location not found in current context.');
        }

        $locationId = (int) $location->getId();
        $keeper = $this->valueKeeper->find($locationId);
        $edited = $keeper === null ? $location : clone $location;
        $form = $this->createForm(LocationType::class, $edited);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($keeper !== null) {
                $this->addFlash('success', $keeper->save($locationId, $edited, $user));

                return $this->redirectToRoute('app_admin_location_edit', ['id' => $locationId]);
            }

            $entityManager->flush();

            $this->entityActionDispatcher->dispatch(EntityAction::UpdateLocation, $location->getId());

            $this->addFlash('success', $this->translator->trans('admin_location.flash_updated'));

            return $this->redirectToRoute('app_admin_location_edit', ['id' => $location->getId()]);
        }

        $eventsUsingLocation = $this->eventService->findByLocation($location);

        return $this->render('admin/location/edit.html.twig', [
            'active' => 'location',
            'location' => $location,
            'form' => $form,
            'keeperNotice' => $keeper?->getNotice($locationId),
            'events_using_location' => $eventsUsingLocation,
            'adminTop' => $this->buildEditTop($location, count($eventsUsingLocation)),
        ]);
    }

    #[Route('/{id}/delete', name: 'app_admin_location_delete', methods: ['POST'])]
    public function delete(Request $request, Location $location, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('admin_location_delete' . $location->getId(), (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }

        $this->denyAccessUnlessGranted(PermissionAttribute::LOCATION_DELETE, $location);

        if (!$this->locationFilterService->isLocationAccessible($location->getId())) {
            throw $this->createNotFoundException('Location not found in current context.');
        }

        $eventsUsingLocation = $this->eventService->findByLocation($location);
        if (count($eventsUsingLocation) > 0) {
            $this->addFlash('error', $this->translator->trans('admin_location.flash_delete_blocked', [
                '%count%' => count($eventsUsingLocation),
            ]));

            return $this->redirectToRoute('app_admin_location_edit', ['id' => $location->getId()]);
        }

        $locationId = $location->getId();
        $this->changeProposalService->removeForTarget(ChangeTarget::TARGET_TYPE, $locationId);
        $entityManager->remove($location);
        $entityManager->flush();

        $this->entityActionDispatcher->dispatch(EntityAction::DeleteLocation, $locationId);

        $this->addFlash('success', $this->translator->trans('admin_location.flash_deleted'));

        return $this->redirectToRoute('app_admin_location');
    }

    #[Route('/add', name: 'app_admin_location_add', methods: ['GET', 'POST'])]
    public function add(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::LOCATION_CREATE);

        $location = new Location();
        $form = $this->createForm(LocationType::class, $location);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $location->setCreatedAt(new DateTimeImmutable());
            $location->setUser($this->getUser());

            $entityManager->persist($location);
            $entityManager->flush();

            $this->entityActionDispatcher->dispatch(EntityAction::CreateLocation, $location->getId());

            $this->addFlash('success', $this->translator->trans('admin_location.flash_created'));

            return $this->redirectToRoute('app_admin_location_edit', ['id' => $location->getId()]);
        }

        return $this->render('admin/location/edit.html.twig', [
            'active' => 'location',
            'location' => $location,
            'form' => $form,
            'events_using_location' => [],
            'adminTop' => $this->buildEditTop($location, 0),
        ]);
    }

    #[Route('/quick-create', name: 'app_admin_location_quick_create', methods: ['POST'])]
    public function quickCreate(Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->denyAccessUnlessGranted(PermissionAttribute::LOCATION_CREATE);

        $location = new Location();
        $form = $this->createForm(LocationType::class, $location);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->json([
                'errors' => $this->collectFieldErrors($form),
                'global' => $this->collectGlobalErrors($form),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $location->setCreatedAt(new DateTimeImmutable());
        $location->setUser($this->getUser());

        $entityManager->persist($location);
        $entityManager->flush();

        $this->entityActionDispatcher->dispatch(EntityAction::CreateLocation, $location->getId());

        return $this->json([
            'id' => $location->getId(),
            'name' => $location->getName(),
        ], Response::HTTP_CREATED);
    }

    /**
     * @return array<string, string>
     */
    private function collectFieldErrors(FormInterface $form): array
    {
        $errors = [];
        foreach ($form->all() as $name => $child) {
            $childErrors = $child->getErrors(true);
            if (count($childErrors) > 0) {
                $errors[$name] = $childErrors[0]->getMessage();
            }
        }

        return $errors;
    }

    /**
     * @return array<int, string>
     */
    private function collectGlobalErrors(FormInterface $form): array
    {
        $errors = [];
        foreach ($form->getErrors() as $error) {
            $errors[] = $error->getMessage();
        }

        return $errors;
    }

    private function buildEditTop(Location $location, int $eventsUsingCount): AdminTop
    {
        $isNew = $location->getId() === null;

        $title = $isNew ? $this->translator->trans('admin_location.page_title_create') : $location->getName() ?? '';
        $escapedTitle = htmlspecialchars($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $escapedTitle)),
        ];

        if (!$isNew && $eventsUsingCount > 0) {
            $info[] = new AdminTopInfoHtml(sprintf(
                '<strong>%d</strong>&nbsp;%s',
                $eventsUsingCount,
                $this->translator->trans('admin_location.summary_events_using'),
            ));
        }

        return new AdminTop(info: $info, actions: [
            new AdminTopActionButton(
                label: $this->translator->trans('global.button_back'),
                target: $this->generateUrl('app_admin_location'),
                icon: 'arrow-left',
            ),
        ]);
    }
}
