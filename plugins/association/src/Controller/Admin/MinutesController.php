<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\Actions\AdminTopActionForm;
use App\Admin\Top\AdminTop;
use App\Admin\Top\AdminTopActionInterface;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Entity\User;
use DateTimeImmutable;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\Meeting;
use Plugin\Association\Entity\Minutes;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\ResolutionKind;
use Plugin\Association\Entity\ResolutionOutcome;
use Plugin\Association\Entity\SignatureRole;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\AssemblyService;
use Plugin\Association\Service\MinutesService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\RegisterService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association')]
#[IsGranted(RegisterChecker::READ_ATTRIBUTE)]
final class MinutesController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly AssemblyService $assemblies,
        private readonly MinutesService $minutes,
        private readonly RegisterService $register,
    ) {
        parent::__construct($translator, 'resolutions');
    }

    #[Route('/assemblies/{id}/minutes', name: 'app_admin_association_minutes', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function latest(int $id): Response
    {
        [$assembly, $meeting] = $this->requireMeeting($id);

        return $this->page($assembly, $meeting, $this->minutes->latest($meeting));
    }

    #[Route(
        '/assemblies/{id}/minutes/{minutes}',
        name: 'app_admin_association_minutes_version',
        requirements: ['id' => '\d+', 'minutes' => '\d+'],
        methods: ['GET'],
    )]
    public function version(int $id, int $minutes): Response
    {
        [$assembly, $meeting] = $this->requireMeeting($id);

        return $this->page($assembly, $meeting, $this->requireMinutes($meeting, $minutes));
    }

    #[Route(
        '/assemblies/{id}/minutes/{minutes}/print',
        name: 'app_admin_association_minutes_print',
        requirements: ['id' => '\d+', 'minutes' => '\d+'],
        methods: ['GET'],
    )]
    public function print(int $id, int $minutes): Response
    {
        [$assembly, $meeting] = $this->requireMeeting($id);
        $version = $this->requireMinutes($meeting, $minutes);

        return $this->render('@Association/admin/minutes/print.html.twig', [
            'assembly' => $assembly,
            'minutes' => $version,
            'body' => $version->getBody() ?? $this->minutes->render($version),
            'roleNames' => $this->roleNames($meeting),
        ]);
    }

    #[Route('/assemblies/{id}/minutes/attendance', name: 'app_admin_association_minutes_attendance', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function attendance(int $id): Response
    {
        [$assembly, $meeting] = $this->requireMeeting($id);

        return $this->render('@Association/admin/minutes/attendance.html.twig', [
            'assembly' => $assembly,
            'meeting' => $meeting,
        ]);
    }

    #[Route('/assemblies/{id}/minutes/start', name: 'app_admin_association_minutes_start', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function start(Request $request, int $id): Response
    {
        $this->requireToken($request, 'association_minutes_start' . $id);
        [$assembly, $meeting] = $this->requireMeeting($id);
        $result = $this->minutes->start($meeting, $this->requireActor());
        if ($result instanceof TranslatableMessage) {
            $this->addFlash('error', $result->trans($this->translator));
        }

        return $this->redirectToMinutes($assembly);
    }

    #[Route(
        '/assemblies/{id}/minutes/{minutes}/{action}',
        name: 'app_admin_association_minutes_action',
        requirements: ['id' => '\d+', 'minutes' => '\d+', 'action' => 'notes|submit|reopen|paper|correct'],
        methods: ['POST'],
    )]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function action(Request $request, int $id, int $minutes, string $action): Response
    {
        $this->requireToken($request, 'association_minutes' . $minutes);
        [$assembly, $meeting] = $this->requireMeeting($id);
        $version = $this->requireMinutes($meeting, $minutes);
        $actor = $this->requireActor();
        $input = $request->request;
        $result = match ($action) {
            'notes' => $this->minutes->saveNotes($version, $input->all('notes'), $actor),
            'submit' => $this->minutes->submit($version, $actor),
            'reopen' => $this->minutes->reopen($version, $actor),
            'paper' => $this->recordPaper($request, $assembly, $version, $actor),
            default => $this->minutes->correct($version, (string) $input->get('reason'), $actor),
        };
        if ($result instanceof TranslatableMessage) {
            $this->addFlash('error', $result->trans($this->translator));
        }

        return $this->redirectToMinutes($assembly);
    }

    #[Route('/resolutions', name: 'app_admin_association_resolutions', methods: ['GET'])]
    public function registerPage(Request $request): Response
    {
        $organization = $this->requireOrganization();
        $year = $request->query->getInt('year');
        $kind = ResolutionKind::tryFrom($request->query->getString('kind'));
        $outcome = ResolutionOutcome::tryFrom($request->query->getString('outcome'));
        $body = Body::tryFrom($request->query->getString('body'));
        $resolutions = $this->minutes->register($organization, $year === 0 ? null : $year, $kind, $outcome, $body);
        $info = sprintf(
            '<strong>%d</strong>&nbsp;%s',
            count($resolutions),
            htmlspecialchars($this->translator->trans('association_admin_minutes.register_count')),
        );

        return $this->render('@Association/admin/minutes/register.html.twig', [
            'active' => $this->active(),
            'resolutions' => $resolutions,
            'years' => $this->minutes->registerYears($organization),
            'kinds' => ResolutionKind::cases(),
            'outcomes' => ResolutionOutcome::cases(),
            'bodies' => Body::cases(),
            'filter' => ['year' => $year, 'kind' => $kind, 'outcome' => $outcome, 'body' => $body],
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [new AdminTopInfoHtml($info)]),
        ]);
    }

    private function recordPaper(Request $request, Assembly $assembly, Minutes $minutes, User $actor): ?TranslatableMessage
    {
        $input = $request->request;
        $role = SignatureRole::tryFrom((string) $input->get('role')) ?? SignatureRole::Chair;
        $boardMember = $this->register->find($assembly->getOrganization(), (int) $input->get('member'));

        return $this->minutes->recordPaper($minutes, $role, $boardMember, $this->date($input->get('signed_on')), $actor);
    }

    private function page(Assembly $assembly, Meeting $meeting, ?Minutes $minutes): Response
    {
        return $this->render('@Association/admin/minutes/show.html.twig', [
            'active' => $this->active(),
            'assembly' => $assembly,
            'meeting' => $meeting,
            'minutes' => $minutes,
            'latest' => $this->minutes->latest($meeting),
            'startRefusal' => $this->minutes->startRefusal($meeting),
            'submitRefusal' => $minutes === null ? null : $this->minutes->submitRefusal($minutes),
            'correctionRefusal' => $minutes === null ? null : $this->minutes->correctionRefusal($minutes),
            'preview' => $minutes !== null && $minutes->isDraft() ? $this->minutes->render($minutes) : null,
            'noteKeys' => $this->minutes->noteKeys($meeting),
            'signers' => $minutes === null || $minutes->isDraft() ? $this->minutes->signersFor($meeting) : $minutes->getSigners(),
            'roleNames' => $this->roleNames($meeting),
            'boardChoices' => $minutes === null ? [] : $this->minutes->boardChoices($minutes),
            'successor' => $minutes === null ? null : $this->minutes->successor($minutes),
            'today' => $this->minutes->today(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($assembly, $minutes),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function roleNames(Meeting $meeting): array
    {
        $names = [];
        foreach (SignatureRole::cases() as $role) {
            $names[$role->value] = $this->minutes->roleName($meeting, $role);
        }

        return $names;
    }

    private function top(Assembly $assembly, ?Minutes $minutes): AdminTop
    {
        $markup = sprintf('<strong>%s</strong>', htmlspecialchars($assembly->getTitle()));
        $actions = [];
        if ($minutes !== null) {
            $markup .= sprintf(
                ' <span class="tag is-medium is-light">%s</span> <span class="tag is-medium %s">%s</span>',
                htmlspecialchars($this->translator->trans('association_admin_minutes.version', ['%version%' => $minutes->getVersion()])),
                $minutes->getState()->tagVariant(),
                htmlspecialchars($this->translator->trans($minutes->getState()->label())),
            );
            $actions = $this->actions($assembly, $minutes);
        }
        $actions[] = new AdminTopActionButton(
            label: $this->translator->trans('association_admin_minutes.button_attendance'),
            target: $this->generateUrl('app_admin_association_minutes_attendance', ['id' => $assembly->getId()]),
            icon: 'list-check',
        );
        $actions[] = new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $this->generateUrl('app_admin_association_meeting', ['id' => $assembly->getId()]),
            icon: 'arrow-left',
        );

        return new AdminTop(info: [new AdminTopInfoHtml($markup)], actions: $actions);
    }

    /**
     * @return list<AdminTopActionInterface>
     */
    private function actions(Assembly $assembly, Minutes $minutes): array
    {
        $actions = [];
        $route = ['id' => $assembly->getId(), 'minutes' => $minutes->getId()];
        $token = 'association_minutes' . $minutes->getId();
        if ($this->isGranted(RegisterChecker::ATTRIBUTE) && $minutes->isDraft()) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans('association_admin_minutes.button_submit'),
                target: $this->generateUrl('app_admin_association_minutes_action', [...$route, 'action' => 'submit']),
                csrfTokenId: $token,
                icon: 'file-signature',
            );
        }
        if ($this->isGranted(RegisterChecker::ATTRIBUTE) && $minutes->isSigning()) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans('association_admin_minutes.button_reopen'),
                target: $this->generateUrl('app_admin_association_minutes_action', [...$route, 'action' => 'reopen']),
                csrfTokenId: $token,
                icon: 'rotate-left',
                variant: 'is-warning',
                confirm: $this->translator->trans('association_admin_minutes.confirm_reopen'),
            );
        }
        $actions[] = new AdminTopActionButton(
            label: $this->translator->trans('association_admin_minutes.button_print'),
            target: $this->generateUrl('app_admin_association_minutes_print', $route),
            icon: 'print',
        );

        return $actions;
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

    private function redirectToMinutes(Assembly $assembly): Response
    {
        return $this->redirectToRoute('app_admin_association_minutes', ['id' => $assembly->getId()]);
    }

    private function requireOrganization(): Organization
    {
        return $this->organizations->current() ?? throw $this->createNotFoundException('No association for the current scope.');
    }

    /**
     * @return array{Assembly, Meeting}
     */
    private function requireMeeting(int $id): array
    {
        $assembly = $this->assemblies->find($this->requireOrganization(), $id);
        $meeting = $assembly?->getMeeting();
        if ($assembly === null || $meeting === null) {
            throw $this->createNotFoundException('No held meeting for this assembly.');
        }

        return [$assembly, $meeting];
    }

    private function requireMinutes(Meeting $meeting, int $id): Minutes
    {
        return $this->minutes->find($meeting, $id) ?? throw $this->createNotFoundException('Minutes not found for this meeting.');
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
