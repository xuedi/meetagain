<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Entity\User;
use DateTimeImmutable;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\Demand;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\DemandService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\RegisterService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/demands')]
#[IsGranted(RegisterChecker::READ_ATTRIBUTE)]
final class DemandController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly DemandService $demands,
        private readonly RegisterService $register,
    ) {
        parent::__construct($translator, 'demands');
    }

    #[Route('', name: 'app_admin_association_demands', methods: ['GET'])]
    public function list(): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $today = $this->demands->today();
        $rows = [];
        foreach ($this->demands->all($organization) as $demand) {
            $rows[] = ['demand' => $demand, 'state' => $this->demands->state($demand, $today), 'counter' => $this->demands->counter($demand, $today)];
        }
        $summary = htmlspecialchars($this->translator->trans('association_admin_demands.summary_total'));

        return $this->render('@Association/admin/demands/list.html.twig', [
            'active' => $this->active(),
            'rows' => $rows,
            'members' => $this->register->current($organization),
            'today' => $today,
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [new AdminTopInfoHtml(sprintf('<strong>%d</strong>&nbsp;%s', count($rows), $summary))]),
        ]);
    }

    #[Route('/new', name: 'app_admin_association_demands_new', methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function recordPaper(Request $request): Response
    {
        $this->requireToken($request, 'association_demands_new');
        $organization = $this->requireOrganization();
        $initiator = $this->member($organization, (int) $request->request->get('initiator'));
        $startedOn = $this->date($request->request->get('started_on'));
        $result =
            $initiator === null || $startedOn === null
                ? new TranslatableMessage('association_demand.refusal_initiator')
                : $this->demands->recordPaperDemand(
                    $organization,
                    $initiator,
                    (string) $request->request->get('purpose'),
                    (string) $request->request->get('reasons'),
                    $startedOn,
                    $this->requireActor(),
                );
        if ($result instanceof TranslatableMessage) {
            $this->addFlash('error', $result->trans($this->translator));

            return $this->redirectToRoute('app_admin_association_demands');
        }

        return $this->redirectToShow($result);
    }

    #[Route('/{id}', name: 'app_admin_association_demands_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $organization = $this->requireOrganization();
        $demand = $this->requireDemand($organization, $id);
        $today = $this->demands->today();
        $state = $this->demands->state($demand, $today);
        $signed = [];
        foreach ($demand->getSupporters() as $supporter) {
            if ($supporter->isOnPaper()) {
                $signed[(int) $supporter->getMember()?->getId()] = true;
            }
        }

        return $this->render('@Association/admin/demands/show.html.twig', [
            'active' => $this->active(),
            'demand' => $demand,
            'state' => $state,
            'counter' => $this->demands->counter($demand, $today),
            'textForm' => $this->demands->textFormAllowed($organization),
            'signatureChoices' => array_values(array_filter(
                $this->register->current($organization),
                static fn(Member $member): bool => !isset($signed[(int) $member->getId()]),
            )),
            'today' => $today,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($demand, $state->label(), $state->tagVariant()),
        ]);
    }

    #[Route(
        '/{id}/{action}',
        name: 'app_admin_association_demands_action',
        requirements: ['id' => '\d+', 'action' => 'signatures|refuse|convene'],
        methods: ['POST'],
    )]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function action(Request $request, int $id, string $action): Response
    {
        $this->requireToken($request, 'association_demands_action' . $id);
        $organization = $this->requireOrganization();
        $demand = $this->requireDemand($organization, $id);
        $actor = $this->requireActor();
        $result = match ($action) {
            'signatures' => $this->signatures($organization, $demand, $request, $actor),
            'refuse' => $this->demands->refuse($demand, (string) $request->request->get('reason'), $actor),
            default => $this->demands->convene($demand, $actor, $request->getLocale()),
        };
        if ($result instanceof TranslatableMessage) {
            $this->addFlash('error', $result->trans($this->translator));
        }
        if ($result instanceof Assembly) {
            return $this->redirectToRoute('app_admin_association_assemblies_show', ['id' => $result->getId()]);
        }

        return $this->redirectToShow($demand);
    }

    private function signatures(Organization $organization, Demand $demand, Request $request, User $actor): ?TranslatableMessage
    {
        $members = [];
        foreach ($request->request->all('members') as $memberId) {
            $member = $this->member($organization, (int) $memberId);
            if ($member !== null) {
                $members[] = $member;
            }
        }
        $signedOn = $this->date($request->request->get('signed_on'));
        if ($signedOn === null) {
            return new TranslatableMessage('association_demand.refusal_signatures');
        }

        return $this->demands->recordSignatures($demand, $members, $signedOn, $actor);
    }

    private function top(Demand $demand, string $stateLabel, string $variant): AdminTop
    {
        $markup = sprintf(
            '<strong>%s</strong> <span class="tag is-medium %s">%s</span>',
            htmlspecialchars($this->translator->trans('association_admin_demands.page_title', ['%date%' => $demand->getStartedOn()->format('Y-m-d')])),
            $variant,
            htmlspecialchars($this->translator->trans($stateLabel)),
        );

        return new AdminTop(info: [new AdminTopInfoHtml($markup)], actions: [
            new AdminTopActionButton(
                label: $this->translator->trans('global.button_back'),
                target: $this->generateUrl('app_admin_association_demands'),
                icon: 'arrow-left',
            ),
        ]);
    }

    private function member(Organization $organization, int $id): ?Member
    {
        return $id === 0 ? null : $this->register->find($organization, $id);
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value);

        return $date === false ? null : $date;
    }

    private function requireToken(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    private function redirectToShow(Demand $demand): Response
    {
        return $this->redirectToRoute('app_admin_association_demands_show', ['id' => $demand->getId()]);
    }

    private function requireOrganization(): Organization
    {
        return $this->organizations->current() ?? throw $this->createNotFoundException('No association in this scope.');
    }

    private function requireDemand(Organization $organization, int $id): Demand
    {
        return $this->demands->find($organization, $id) ?? throw $this->createNotFoundException('Demand not found in the current association.');
    }

    private function requireActor(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Login required.');
        }

        return $user;
    }
}
