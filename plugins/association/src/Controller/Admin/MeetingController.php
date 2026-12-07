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
use Plugin\Association\Entity\Cast;
use Plugin\Association\Entity\Choice;
use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\Elector;
use Plugin\Association\Entity\Meeting;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Presence;
use Plugin\Association\Entity\Resolution;
use Plugin\Association\Entity\ResolutionKind;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\AssemblyService;
use Plugin\Association\Service\CircularService;
use Plugin\Association\Service\MeetingService;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\RegisterService;
use Plugin\Association\Service\ResolutionService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/assemblies/{id}/meeting', requirements: ['id' => '\d+'])]
#[IsGranted(RegisterChecker::READ_ATTRIBUTE)]
final class MeetingController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly AssemblyService $assemblies,
        private readonly MeetingService $meetings,
        private readonly ResolutionService $resolutions,
        private readonly CircularService $circulars,
        private readonly RegisterService $register,
        private readonly OfficeService $offices,
    ) {
        parent::__construct($translator, 'assemblies');
    }

    #[Route('', name: 'app_admin_association_meeting', methods: ['GET'])]
    public function console(int $id): Response
    {
        $assembly = $this->requireAssembly($id);
        $organization = $assembly->getOrganization();
        $meeting = $assembly->getMeeting();
        $now = $this->meetings->now();

        return $this->render('@Association/admin/meeting/console.html.twig', [
            'active' => $this->active(),
            'assembly' => $assembly,
            'meeting' => $meeting,
            'openRefusal' => $meeting === null ? $this->meetings->openRefusal($assembly, $now) : null,
            'warnings' => $this->meetings->warnings($assembly),
            'members' => $this->register->current($organization),
            'offices' => $this->offices->all($organization),
            'kinds' => $this->resolutions->kindsFor($assembly),
            'replies' => $this->replies($meeting),
            'circularRefusal' => $this->circularRefusal($meeting),
            'channels' => [DeliveryChannel::Email, DeliveryChannel::Letter, DeliveryChannel::Handover],
            'isLive' => $meeting !== null && $this->meetings->isLive($meeting),
            'weights' => $meeting === null ? [] : $this->weights($meeting),
            'weightPresent' => $meeting === null ? 0 : $this->meetings->weightPresent($meeting),
            'presence' => $meeting === null ? [] : $this->meetings->presence($meeting),
            'quorumNeeded' => $meeting === null ? null : $this->meetings->quorumNeeded($meeting),
            'quorate' => $meeting !== null && $this->meetings->quorate($meeting),
            'voting' => $meeting === null ? null : $this->resolutions->voting($meeting),
            'assentChoices' => $meeting === null ? [] : $this->assentChoices($meeting),
            'secondRounds' => $meeting === null ? [] : $this->secondRounds($meeting),
            'now' => $now,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($assembly),
        ]);
    }

    #[Route('/open', name: 'app_admin_association_meeting_open', methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function open(Request $request, int $id): Response
    {
        $this->requireToken($request, 'association_meeting_open' . $id);
        $assembly = $this->requireAssembly($id);
        $openedAt = $this->moment($request->request->get('opened_at')) ?? $this->meetings->now();
        $result = $this->meetings->open(
            $assembly,
            $this->requireActor(),
            $this->member($assembly->getOrganization(), (int) $request->request->get('chair')),
            $this->member($assembly->getOrganization(), (int) $request->request->get('minute_taker')),
            $openedAt,
        );
        if ($result instanceof TranslatableMessage) {
            $this->addFlash('error', $result->trans($this->translator));
        }

        return $this->redirectToConsole($assembly);
    }

    #[Route('/close', name: 'app_admin_association_meeting_close', methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function close(Request $request, int $id): Response
    {
        $this->requireToken($request, 'association_meeting_close' . $id);
        [$assembly, $meeting] = $this->requireMeeting($id);
        $closedAt = $this->moment($request->request->get('closed_at')) ?? $this->meetings->now();
        $this->flashRefusal($this->meetings->close($meeting, $closedAt, $this->requireActor()));

        return $this->redirectToConsole($assembly);
    }

    #[Route('/voters/{voter}/presence', name: 'app_admin_association_meeting_presence', requirements: ['voter' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function presence(Request $request, int $id, int $voter): Response
    {
        $this->requireToken($request, 'association_meeting_presence' . $voter);
        [$assembly, $meeting] = $this->requireMeeting($id);
        $row = $this->requireVoter($meeting, $voter);
        $done = $request->request->get('presence') === Presence::Room->value
            ? $this->meetings->checkIn($row, Presence::Room, $this->requireActor())
            : $this->meetings->checkOut($row);
        if (!$done) {
            $this->addFlash('error', 'association_admin_meeting.flash_presence_refused');
        }

        return $this->redirectToConsole($assembly, 'meeting-electorate');
    }

    #[Route('/voters/{voter}/proxy', name: 'app_admin_association_meeting_proxy', requirements: ['voter' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function proxy(Request $request, int $id, int $voter): Response
    {
        $this->requireToken($request, 'association_meeting_proxy' . $voter);
        [$assembly, $meeting] = $this->requireMeeting($id);
        $giver = $this->requireVoter($meeting, $voter);
        $actor = $this->requireActor();
        if ($request->request->getBoolean('revoke')) {
            $this->meetings->revokeProxy($giver, $actor);

            return $this->redirectToConsole($assembly, 'meeting-electorate');
        }

        $holder = $this->meetings->voter($meeting, (int) $request->request->get('holder'));
        $receivedOn = $this->date($request->request->get('received_on'));
        $refusal =
            $holder === null || $receivedOn === null
                ? new TranslatableMessage('association_admin_meeting.refusal_proxy')
                : $this->meetings->grantProxy($giver, $holder, $receivedOn, $actor);
        $this->flashRefusal($refusal);

        return $this->redirectToConsole($assembly, 'meeting-electorate');
    }

    #[Route('/resolutions', name: 'app_admin_association_meeting_prepare', methods: ['POST'])]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function prepare(Request $request, int $id): Response
    {
        $this->requireToken($request, 'association_meeting_prepare' . $id);
        [$assembly, $meeting] = $this->requireMeeting($id);
        $organization = $assembly->getOrganization();
        $item = null;
        foreach ($assembly->getAgenda() as $candidate) {
            $item = $candidate->getId() === (int) $request->request->get('item') ? $candidate : $item;
        }
        $kind = ResolutionKind::tryFrom((string) $request->request->get('kind'));
        $officeId = (int) $request->request->get('office');
        $office = $officeId === 0 ? null : $this->offices->find($organization, $officeId);
        $candidates = [];
        foreach ($request->request->all('candidates') as $memberId) {
            $member = $this->member($organization, (int) $memberId);
            if ($member !== null) {
                $candidates[] = $member;
            }
        }
        $result =
            $item === null || $kind === null
                ? new TranslatableMessage('association_admin_meeting.refusal_wording')
                : $this->resolutions->prepare($meeting, $item, $kind, (string) $request->request->get('wording'), $office, $candidates, $this->requireActor());
        if ($result instanceof TranslatableMessage) {
            $this->addFlash('error', $result->trans($this->translator));
        }

        return $this->redirectToConsole($assembly, 'meeting-resolutions');
    }

    #[Route(
        '/resolutions/{resolution}/{action}',
        name: 'app_admin_association_meeting_resolution',
        requirements: [
            'resolution' => '\d+',
            'action' => 'drop|open|count|close|assent|reject|correct|second-round|exclude|lift|reply|close-circular',
        ],
        methods: ['POST'],
    )]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function resolution(Request $request, int $id, int $resolution, string $action): Response
    {
        $this->requireToken($request, 'association_meeting_resolution' . $resolution);
        [$assembly, $meeting] = $this->requireMeeting($id);
        $row = $this->resolutions->find($meeting, $resolution) ?? throw $this->createNotFoundException('Resolution not found for this meeting.');
        $actor = $this->requireActor();
        $input = $request->request;
        $candidateVotes = array_map(intval(...), $input->all('candidate'));
        $refusal = match ($action) {
            'drop' => $this->resolutions->drop($row, $actor) ? null : new TranslatableMessage('association_admin_meeting.refusal_closed'),
            'open' => $this->resolutions->openVote($row, $input->getBoolean('secret'), $actor),
            'count' => $this->resolutions->countRoom(
                $row,
                (int) $input->get('yes'),
                (int) $input->get('no'),
                (int) $input->get('abstain'),
                $candidateVotes,
                $actor,
            ),
            'close' => $this->resolutions->close($row, $actor),
            'assent' => $this->assent($meeting, $row, $request, $actor),
            'reject' => $this->resolutions->rejectAwaiting($row, $actor) ? null : new TranslatableMessage('association_admin_meeting.refusal_assent'),
            'correct' => $this->resolutions->correct(
                $row,
                (int) $input->get('yes'),
                (int) $input->get('no'),
                (int) $input->get('abstain'),
                $candidateVotes,
                (string) $input->get('reason'),
                $actor,
            ),
            'exclude' => $this->exclude($meeting, $row, $request, $actor),
            'lift' => $this->lift($meeting, $row, $request, $actor),
            'reply' => $this->reply($meeting, $row, $request, $actor),
            'close-circular' => $this->circulars->close($row, $actor),
            default => $this->resolutions->secondRound($row, $actor),
        };
        $this->flashRefusal($refusal);

        return $this->redirectToConsole($assembly, 'resolution-' . $resolution);
    }

    #[Route(
        '/candidates/{candidate}/{action}',
        name: 'app_admin_association_meeting_candidate',
        requirements: [
            'candidate' => '\d+',
            'action' => 'accept|refuse|apply',
        ],
        methods: ['POST'],
    )]
    #[IsGranted(RegisterChecker::ATTRIBUTE)]
    public function candidate(Request $request, int $id, int $candidate, string $action): Response
    {
        $this->requireToken($request, 'association_meeting_candidate' . $candidate);
        [$assembly, $meeting] = $this->requireMeeting($id);
        $row = null;
        foreach ($meeting->getResolutions() as $resolution) {
            $row ??= $this->resolutions->candidate($resolution, $candidate);
        }
        if ($row === null) {
            throw $this->createNotFoundException('Candidate not found for this meeting.');
        }
        $actor = $this->requireActor();
        $on = $this->date($request->request->get('date'));
        $refusal = match ($action) {
            'apply' => $this->resolutions->applyToOffice($row, $actor),
            default => $on === null
                ? new TranslatableMessage('association_admin_meeting.refusal_answer')
                : $this->resolutions->answer($row, $action === 'accept', $on, $actor),
        };
        $this->flashRefusal($refusal);

        return $this->redirectToConsole($assembly, 'resolution-' . $row->getResolution()->getId());
    }

    private function assent(Meeting $meeting, Resolution $resolution, Request $request, User $actor): ?TranslatableMessage
    {
        $voter = $this->meetings->voter($meeting, (int) $request->request->get('voter'));
        $receivedOn = $this->date($request->request->get('received_on'));
        if ($voter === null || $receivedOn === null) {
            return new TranslatableMessage('association_admin_meeting.refusal_assent');
        }

        return $this->resolutions->recordAssent($resolution, $voter, $receivedOn, $actor);
    }

    private function exclude(Meeting $meeting, Resolution $resolution, Request $request, User $actor): ?TranslatableMessage
    {
        $voter = $this->meetings->voter($meeting, (int) $request->request->get('voter'));
        if ($voter === null) {
            return new TranslatableMessage('association_admin_meeting.refusal_exclusion');
        }

        return $this->resolutions->exclude($resolution, $voter, (string) $request->request->get('reason'), $actor);
    }

    private function lift(Meeting $meeting, Resolution $resolution, Request $request, User $actor): ?TranslatableMessage
    {
        $voter = $this->meetings->voter($meeting, (int) $request->request->get('voter'));
        $lifted = $voter !== null && $this->resolutions->liftExclusion($resolution, $voter, $actor);

        return $lifted ? null : new TranslatableMessage('association_admin_meeting.refusal_exclusion');
    }

    private function reply(Meeting $meeting, Resolution $resolution, Request $request, User $actor): ?TranslatableMessage
    {
        $voter = $this->meetings->voter($meeting, (int) $request->request->get('voter'));
        $choice = Choice::tryFrom((string) $request->request->get('choice'));
        $channel = DeliveryChannel::tryFrom((string) $request->request->get('channel'));
        $receivedOn = $this->date($request->request->get('received_on'));
        if ($voter === null || $choice === null || $channel === null || $receivedOn === null) {
            return new TranslatableMessage('association_admin_meeting.refusal_reply');
        }

        return $this->circulars->record($resolution, $voter, $choice, $channel, $receivedOn, $actor);
    }

    /**
     * @return array<int, Cast> voter id => reply
     */
    private function replies(?Meeting $meeting): array
    {
        $resolution = $meeting?->getAssembly()->isCircular() === true ? $meeting->getResolutions()[0] ?? null : null;
        $replies = [];
        foreach ($resolution === null ? [] : $this->circulars->replies($resolution) as $cast) {
            $replies[(int) $cast->getVoter()->getId()] = $cast;
        }

        return $replies;
    }

    private function circularRefusal(?Meeting $meeting): ?TranslatableMessage
    {
        $resolution = $meeting?->getAssembly()->isCircular() === true ? $meeting->getResolutions()[0] ?? null : null;

        return $resolution === null ? null : $this->circulars->closeRefusal($resolution);
    }

    /**
     * @return array<int, int> voter id => weight
     */
    private function weights(Meeting $meeting): array
    {
        $weights = [];
        foreach ($meeting->getVoters() as $voter) {
            $weights[(int) $voter->getId()] = $this->meetings->weightOf($voter);
        }

        return $weights;
    }

    /**
     * @return array<int, list<Elector>> resolution id => absent voters who may still consent
     */
    private function assentChoices(Meeting $meeting): array
    {
        $choices = [];
        foreach ($meeting->getResolutions() as $resolution) {
            if ($resolution->isAwaiting()) {
                $choices[(int) $resolution->getId()] = $this->resolutions->assentChoices($resolution);
            }
        }

        return $choices;
    }

    /**
     * @return array<int, bool> resolution id => a second round may follow
     */
    private function secondRounds(Meeting $meeting): array
    {
        $rounds = [];
        foreach ($meeting->getResolutions() as $resolution) {
            $rounds[(int) $resolution->getId()] = $this->resolutions->mayHoldSecondRound($resolution);
        }

        return $rounds;
    }

    private function top(Assembly $assembly): AdminTop
    {
        $meeting = $assembly->getMeeting();
        $stateKey = match (true) {
            $meeting === null => 'association_admin_meeting.state_not_opened',
            $meeting->isClosed() => 'association_admin_meeting.state_closed',
            default => 'association_admin_meeting.state_open',
        };
        $variant = $meeting !== null && !$meeting->isClosed() ? 'is-success' : 'is-light';
        $markup = sprintf(
            '<strong>%s</strong> <span class="tag is-medium %s">%s</span>',
            htmlspecialchars($assembly->getTitle()),
            $variant,
            htmlspecialchars($this->translator->trans($stateKey)),
        );

        $actions = [];
        if ($meeting?->isClosed() === true && !$assembly->isCircular()) {
            $actions[] = new AdminTopActionButton(
                label: $this->translator->trans('association_admin_meeting.button_minutes'),
                target: $this->generateUrl('app_admin_association_minutes', ['id' => $assembly->getId()]),
                icon: 'file-signature',
            );
        }
        $actions[] = new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $this->generateUrl('app_admin_association_assemblies_show', ['id' => $assembly->getId()]),
            icon: 'arrow-left',
        );

        return new AdminTop(info: [new AdminTopInfoHtml($markup)], actions: $actions);
    }

    private function flashRefusal(?TranslatableMessage $refusal): void
    {
        if ($refusal !== null) {
            $this->addFlash('error', $refusal->trans($this->translator));
        }
    }

    private function member(Organization $organization, int $id): ?Member
    {
        return $id === 0 ? null : $this->register->find($organization, $id);
    }

    private function moment(mixed $value): ?DateTimeImmutable
    {
        $moment = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', (string) $value);

        return $moment === false ? null : $moment;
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

    private function redirectToConsole(Assembly $assembly, ?string $fragment = null): Response
    {
        $url = $this->generateUrl('app_admin_association_meeting', ['id' => $assembly->getId()]);

        return $this->redirect($fragment === null ? $url : $url . '#' . $fragment);
    }

    private function requireAssembly(int $id): Assembly
    {
        $organization = $this->organizations->current();
        $assembly = $organization === null ? null : $this->assemblies->find($organization, $id);
        if ($assembly === null) {
            throw $this->createNotFoundException('Assembly not found in the current association.');
        }

        return $assembly;
    }

    /**
     * @return array{Assembly, Meeting}
     */
    private function requireMeeting(int $id): array
    {
        $assembly = $this->requireAssembly($id);
        $meeting = $assembly->getMeeting();
        if ($meeting === null) {
            throw $this->createNotFoundException('The meeting has not been opened.');
        }

        return [$assembly, $meeting];
    }

    private function requireVoter(Meeting $meeting, int $id): Elector
    {
        return $this->meetings->voter($meeting, $id) ?? throw $this->createNotFoundException('Elector not found for this meeting.');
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
