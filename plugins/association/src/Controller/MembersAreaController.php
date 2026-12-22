<?php declare(strict_types=1);

namespace Plugin\Association\Controller;

use App\Controller\AbstractController;
use App\Security\OpenWhileRestricted;
use DateTimeImmutable;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\Body;
use Plugin\Association\Entity\Cast;
use Plugin\Association\Entity\Choice;
use Plugin\Association\Entity\Demand;
use Plugin\Association\Entity\DemandState;
use Plugin\Association\Entity\Elector;
use Plugin\Association\Entity\Meeting;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Minutes;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Presence;
use Plugin\Association\Entity\Resolution;
use Plugin\Association\Entity\SignatureRole;
use Plugin\Association\Service\AssemblyService;
use Plugin\Association\Service\BulletinService;
use Plugin\Association\Service\CircularService;
use Plugin\Association\Service\DemandService;
use Plugin\Association\Service\MeetingService;
use Plugin\Association\Service\MinutesService;
use Plugin\Association\Service\MotionService;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\OverviewService;
use Plugin\Association\Service\RegisterService;
use Plugin\Association\Service\ReportService;
use Plugin\Association\Service\ResolutionService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/association')]
#[IsGranted('ROLE_USER')]
final class MembersAreaController extends AbstractController
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly RegisterService $register,
        private readonly OverviewService $overview,
        private readonly BulletinService $bulletins,
        private readonly AssemblyService $assemblies,
        private readonly OfficeService $offices,
        private readonly MotionService $motions,
        private readonly MeetingService $meetings,
        private readonly ResolutionService $resolutions,
        private readonly MinutesService $minutes,
        private readonly DemandService $demands,
        private readonly CircularService $replies,
        private readonly ReportService $reports,
    ) {}

    #[Route('/news', name: 'app_association_news', methods: ['GET'])]
    public function news(): Response
    {
        [$organization, $member, $today] = $this->viewer(true);
        $meetingReport = $this->bulletins->latestMeetingReport($organization, $today);

        return $this->page('news', 'app_association_news', $organization, $member, $today, [
            'meetingReport' => $meetingReport,
            'timeline' => $this->overview->timeline($organization, $today, $meetingReport),
        ]);
    }

    #[Route('/assembly', name: 'app_association_assembly', methods: ['GET'])]
    public function assembly(): Response
    {
        [$organization, $member, $today] = $this->viewer(true);
        $live = $this->meetings->live($organization);

        return $this->page('assembly', 'app_association_assembly', $organization, $member, $today, [
            ...$this->liveData($live, $member),
            'assembly' => $this->assemblies->nextConvened($organization),
            'window' => $this->motions->window($organization),
            'parameters' => $this->overview->parametersInForce($organization, $today),
            'isBoard' => $this->overview->isBoard(),
            'results' => $live === null ? $this->meetings->latestClosed($organization) : null,
            'toSign' => $this->minutes->awaiting($organization, $this->getAuthedUser()),
            'protocols' => $this->minutes->frozen($organization),
            'circulars' => $this->circulars($organization, Body::Members, $member),
            'demands' => $this->demandRows($organization, $member, $today),
            'member' => $member !== null && !$member->isFormer($today) ? $member : null,
            'textForm' => $this->demands->textFormAllowed($organization),
            'financeReports' => $this->reports->forMembers($organization),
        ]);
    }

    #[Route('/assembly/reports/{report}', name: 'app_association_report', requirements: ['report' => '\d+'], methods: ['GET'])]
    public function report(int $report): Response
    {
        [$organization, $member, $today] = $this->viewer(true);
        $found = null;
        foreach ($this->reports->forMembers($organization) as $candidate) {
            if ($candidate->getId() === $report) {
                $found = $candidate;
            }
        }
        if ($found === null) {
            throw $this->createNotFoundException('No report shown to members with this id.');
        }

        return $this->page('report', 'app_association_assembly', $organization, $member, $today, ['report' => $found]);
    }

    #[Route('/board', name: 'app_association_board', methods: ['GET'])]
    public function board(): Response
    {
        [$organization, $member, $today] = $this->boardViewer();
        $live = $this->meetings->live($organization, Body::Board);

        return $this->page('board', 'app_association_board', $organization, $member, $today, [
            ...$this->liveData($live, $member),
            'assembly' => $this->assemblies->nextConvened($organization, Body::Board),
            'parameters' => $this->overview->parametersInForce($organization, $today),
            'results' => $live === null ? $this->meetings->latestClosed($organization, Body::Board) : null,
            'toSign' => $this->minutes->awaiting($organization, $this->getAuthedUser(), Body::Board),
            'protocols' => $this->minutes->frozen($organization, Body::Board),
            'circulars' => $this->circulars($organization, Body::Board, $member),
        ]);
    }

    #[Route('/circular/{resolution}/reply', name: 'app_association_circular_reply', requirements: ['resolution' => '\d+'], methods: ['POST'])]
    #[OpenWhileRestricted]
    public function reply(Request $request, int $resolution): Response
    {
        if (!$this->isCsrfTokenValid('association_circular_reply' . $resolution, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        [$organization, $member, $today] = $this->viewer(true);
        $entry = null;
        foreach (Body::cases() as $body) {
            if ($body === Body::Board && !$this->overview->seesBoardPage($organization, $member, $today)) {
                continue;
            }
            foreach ($this->circulars($organization, $body, $member) as $candidate) {
                $entry = $candidate['resolution']->getId() === $resolution ? $candidate : $entry;
            }
        }
        if ($entry === null || $entry['voter'] === null) {
            throw $this->createNotFoundException('No circular awaiting this account.');
        }
        $refusal = $this->replies->reply(
            $entry['resolution'],
            $entry['voter'],
            Choice::tryFrom((string) $request->request->get('choice')),
            $this->getAuthedUser(),
        );
        if ($refusal !== null) {
            $this->addFlash('error', $refusal->trans($this->translator));
        }
        if ($refusal === null) {
            $this->addFlash('success', 'association_membership.circular_replied');
        }

        return $this->redirectToRoute($entry['resolution']->getMeeting()->getAssembly()->isBoard() ? 'app_association_board' : 'app_association_assembly');
    }

    #[Route('/demands', name: 'app_association_demand_start', methods: ['POST'])]
    #[OpenWhileRestricted]
    public function startDemand(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('association_demand_start', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        [$organization, $member] = $this->viewer(true);
        $result = $member === null
            ? new TranslatableMessage('association_demand.refusal_initiator')
            : $this->demands->start(
                $organization,
                $member,
                (string) $request->request->get('purpose'),
                (string) $request->request->get('reasons'),
                $this->getAuthedUser(),
                $request->getLocale(),
            );
        if ($result instanceof TranslatableMessage) {
            $this->addFlash('error', $result->trans($this->translator));
        } else {
            $this->addFlash('success', 'association_membership.demand_started');
        }

        return $this->redirectToRoute('app_association_assembly', ['_fragment' => 'association-demands']);
    }

    #[Route(
        '/demands/{demand}/{action}',
        name: 'app_association_demand_action',
        requirements: ['demand' => '\d+', 'action' => 'support|unsupport|withdraw'],
        methods: ['POST'],
    )]
    #[OpenWhileRestricted]
    public function demandAction(Request $request, int $demand, string $action): Response
    {
        if (!$this->isCsrfTokenValid('association_demand' . $demand, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        [$organization, $member] = $this->viewer(true);
        $row = $this->demands->find($organization, $demand);
        if ($row === null || $member === null) {
            throw $this->createNotFoundException('No such demand for this account.');
        }
        $user = $this->getAuthedUser();
        $refusal = match ($action) {
            'support' => $this->demands->support($row, $member, $user, $request->getLocale()),
            'unsupport' => $this->demands->withdrawSupport($row, $member, $user) ? null : new TranslatableMessage('association_demand.refusal_support'),
            default => $this->demands->withdraw($row, $member, $user) ? null : new TranslatableMessage('association_demand.refusal_closed'),
        };
        if ($refusal !== null) {
            $this->addFlash('error', $refusal->trans($this->translator));
        }

        return $this->redirectToRoute('app_association_assembly', ['_fragment' => 'association-demands']);
    }

    #[Route('/assembly/minutes/{minutes}', name: 'app_association_minutes', requirements: ['minutes' => '\d+'], methods: ['GET'])]
    public function minutes(int $minutes): Response
    {
        [$organization, $member, $today] = $this->viewer(true);
        $version = $this->readableMinutes($organization, $minutes);

        return $this->page('minutes', 'app_association_assembly', $organization, $member, $today, [
            'minutes' => $version,
            'roles' => $this->minutes->rolesFor($version, $this->getAuthedUser()),
            'successor' => $this->minutes->successor($version),
        ]);
    }

    #[Route('/assembly/minutes/{minutes}/sign', name: 'app_association_minutes_sign', requirements: ['minutes' => '\d+'], methods: ['POST'])]
    #[OpenWhileRestricted]
    public function sign(Request $request, int $minutes): Response
    {
        if (!$this->isCsrfTokenValid('association_minutes_sign' . $minutes, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        [$organization] = $this->viewer(true);
        $version = $this->readableMinutes($organization, $minutes);
        $role = SignatureRole::tryFrom((string) $request->request->get('role'));
        $refusal = $role === null || !$request->request->getBoolean('read')
            ? new TranslatableMessage('association_minutes.refusal_confirm_read')
            : $this->minutes->signOnline($version, $role, $this->getAuthedUser());
        if ($refusal !== null) {
            $this->addFlash('error', $refusal->trans($this->translator));
        }
        if ($refusal === null) {
            $this->addFlash('success', 'association_membership.minutes_signed');
        }

        return $this->redirectToRoute('app_association_minutes', ['minutes' => $minutes]);
    }

    private function readableMinutes(Organization $organization, int $id): Minutes
    {
        $user = $this->getAuthedUser();
        $member = $this->register->linkedMember($organization, $user);
        $seesBoard = $this->overview->seesBoardRecords($organization, $member, $this->register->today());

        return $this->minutes->findReadable($organization, $id, $user, $seesBoard) ?? throw $this->createNotFoundException('No minutes to read here.');
    }

    #[Route('/assembly/presence', name: 'app_association_assembly_presence', methods: ['POST'], defaults: ['body' => 'members'])]
    #[Route('/board/presence', name: 'app_association_board_presence', methods: ['POST'], defaults: ['body' => 'board'])]
    #[OpenWhileRestricted]
    public function presence(Request $request, string $body): Response
    {
        if (!$this->isCsrfTokenValid('association_assembly_presence', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $voter = $this->liveVoter(Body::from($body));
        $done = $request->request->get('presence') === Presence::Online->value
            ? $this->meetings->checkIn($voter, Presence::Online, $this->getAuthedUser())
            : $voter->getPresence() === Presence::Online && $this->meetings->checkOut($voter);
        if (!$done) {
            $this->addFlash('error', 'association_membership.presence_refused');
        }

        return $this->redirectToRoute($body === Body::Board->value ? 'app_association_board' : 'app_association_assembly');
    }

    #[Route(
        '/assembly/vote/{resolution}',
        name: 'app_association_assembly_vote',
        requirements: ['resolution' => '\d+'],
        methods: ['POST'],
        defaults: ['body' => 'members'],
    )]
    #[Route(
        '/board/vote/{resolution}',
        name: 'app_association_board_vote',
        requirements: ['resolution' => '\d+'],
        methods: ['POST'],
        defaults: ['body' => 'board'],
    )]
    #[OpenWhileRestricted]
    public function vote(Request $request, int $resolution, string $body): Response
    {
        if (!$this->isCsrfTokenValid('association_assembly_vote' . $resolution, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $voter = $this->liveVoter(Body::from($body));
        $row = $this->resolutions->find($voter->getMeeting(), $resolution) ?? throw $this->createNotFoundException('No such vote in the open meeting.');
        $answer = (string) $request->request->get('choice');
        $candidate = str_starts_with($answer, 'candidate-') ? $this->resolutions->candidate($row, (int) substr($answer, 10)) : null;
        $refusal = $this->resolutions->cast($row, $voter, Choice::tryFrom($answer), $candidate, $this->getAuthedUser());
        if ($refusal !== null) {
            $this->addFlash('error', $refusal->trans($this->translator));
        }
        if ($refusal === null) {
            $this->addFlash('success', 'association_membership.vote_recorded');
        }

        return $this->redirectToRoute($body === Body::Board->value ? 'app_association_board' : 'app_association_assembly');
    }

    private function liveVoter(Body $body): Elector
    {
        [$organization, $member] = $body === Body::Board ? $this->boardViewer() : $this->viewer(true);
        $live = $this->meetings->live($organization, $body);
        $voter = $live === null || $member === null ? null : $this->meetings->voterFor($live, $member);
        if ($voter === null) {
            throw $this->createNotFoundException('No vote in an open meeting for this account.');
        }

        return $voter;
    }

    /**
     * @return array<string, mixed>
     */
    private function liveData(?Meeting $live, ?Member $member): array
    {
        $voter = $live === null || $member === null ? null : $this->meetings->voterFor($live, $member);
        $voting = $live === null ? null : $this->resolutions->voting($live);

        return [
            'live' => $live,
            'voter' => $voter,
            'onlineAllowed' => $live !== null && $this->meetings->allowsOnline($live),
            'voting' => $voting,
            'mayCast' => $voting !== null && $voter !== null && $this->resolutions->mayCast($voting, $voter),
            'cast' => $voting === null || $voter === null ? null : $this->resolutions->castOf($voting, $voter),
            'excluded' => $voting !== null && $voter !== null && $voting->isExcluded($voter),
            'proxies' => $voter === null ? 0 : count($this->meetings->proxiesHeldBy($voter)),
        ];
    }

    /**
     * @return list<array{assembly: Assembly, resolution: Resolution, voter: ?Elector, cast: ?Cast, mayReply: bool}>
     */
    private function circulars(Organization $organization, Body $body, ?Member $member): array
    {
        $entries = [];
        foreach ($this->assemblies->openCirculars($organization, $body) as $assembly) {
            $meeting = $assembly->getMeeting();
            $resolution = $meeting?->getResolutions()[0] ?? null;
            if ($meeting === null || $resolution === null) {
                continue;
            }
            $voter = $member === null ? null : $this->meetings->voterFor($meeting, $member);
            $entries[] = [
                'assembly' => $assembly,
                'resolution' => $resolution,
                'voter' => $voter,
                'cast' => $voter === null ? null : $this->resolutions->castOf($resolution, $voter),
                'mayReply' => $voter !== null && $this->replies->mayReply($resolution, $voter),
            ];
        }

        return $entries;
    }

    /**
     * @return list<array{demand: Demand, counter: array{valid: int, online: int, threshold: int, base: int, met: bool, metOn: ?DateTimeImmutable}, state: DemandState, supports: bool, signed: bool}>
     */
    private function demandRows(Organization $organization, ?Member $member, DateTimeImmutable $today): array
    {
        $rows = [];
        foreach ($this->demands->open($organization) as $demand) {
            $supporter = $member === null ? null : $demand->supporterFor($member);
            $rows[] = [
                'demand' => $demand,
                'counter' => $this->demands->counter($demand, $today),
                'state' => $this->demands->state($demand, $today),
                'supports' => $supporter !== null,
                'signed' => $supporter?->isOnPaper() === true,
            ];
        }

        return $rows;
    }

    /**
     * @return array{Organization, ?Member, DateTimeImmutable}
     */
    private function boardViewer(): array
    {
        [$organization, $member, $today] = $this->viewer(true);
        if (!$this->overview->seesBoardPage($organization, $member, $today)) {
            throw $this->createNotFoundException('The board page is for board members in office.');
        }

        return [$organization, $member, $today];
    }

    #[Route('/members', name: 'app_association_members', methods: ['GET'])]
    public function members(): Response
    {
        [$organization, $member, $today] = $this->viewer(true);

        return $this->page('members', 'app_association_members', $organization, $member, $today, [
            'directory' => $this->overview->directory($this->register->current($organization)),
            'member' => $member !== null && !$member->isFormer($today) ? $member : null,
        ]);
    }

    #[Route('/club', name: 'app_association_club', methods: ['GET'])]
    public function club(): Response
    {
        [$organization, $member, $today] = $this->viewer(false);

        return $this->page('club', 'app_association_club', $organization, $member, $today, [
            'bylaws' => $this->overview->bylaws($organization, $today),
            'holders' => $this->offices->currentHolders($organization),
            'representation' => $this->offices->representation($organization),
            'figures' => $this->overview->figures($this->register->current($organization), $today),
        ]);
    }

    /**
     * @return array{Organization, ?Member, DateTimeImmutable}
     */
    private function viewer(bool $membersOnly): array
    {
        $organization = $this->organizations->currentWhereActive();
        if ($organization === null) {
            throw $this->createNotFoundException('No association in this scope.');
        }
        $today = $this->register->today();
        $member = $this->register->linkedMember($organization, $this->getAuthedUser());
        if ($membersOnly && !$this->overview->seesMembersArea($member, $today)) {
            throw $this->createNotFoundException('The members area is for linked members and the board.');
        }

        return [$organization, $member, $today];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function page(string $template, string $route, Organization $organization, ?Member $member, DateTimeImmutable $today, array $data): Response
    {
        $data['organization'] = $organization;
        $data['menu'] = $this->overview->menu($organization, $member, $today, $route);
        $data['today'] = $today;

        return $this->render('@Association/membership/' . $template . '.html.twig', $data);
    }
}
