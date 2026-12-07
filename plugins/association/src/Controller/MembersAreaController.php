<?php declare(strict_types=1);

namespace Plugin\Association\Controller;

use App\Controller\AbstractController;
use DateTimeImmutable;
use Plugin\Association\Entity\Choice;
use Plugin\Association\Entity\Elector;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Minutes;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Presence;
use Plugin\Association\Entity\SignatureRole;
use Plugin\Association\Service\AssemblyService;
use Plugin\Association\Service\BulletinService;
use Plugin\Association\Service\MeetingService;
use Plugin\Association\Service\MinutesService;
use Plugin\Association\Service\MotionService;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\OverviewService;
use Plugin\Association\Service\RegisterService;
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
        $voter = $live === null || $member === null ? null : $this->meetings->voterFor($live, $member);
        $voting = $live === null ? null : $this->resolutions->voting($live);

        return $this->page('assembly', 'app_association_assembly', $organization, $member, $today, [
            'assembly' => $this->assemblies->nextConvened($organization),
            'window' => $this->motions->window($organization),
            'parameters' => $this->overview->parametersInForce($organization, $today),
            'isBoard' => $this->overview->isBoard(),
            'live' => $live,
            'voter' => $voter,
            'onlineAllowed' => $live !== null && $this->meetings->allowsOnline($live),
            'voting' => $voting,
            'mayCast' => $voting !== null && $voter !== null && $this->resolutions->mayCast($voting, $voter),
            'cast' => $voting === null || $voter === null ? null : $this->resolutions->castOf($voting, $voter),
            'proxies' => $voter === null ? 0 : count($this->meetings->proxiesHeldBy($voter)),
            'results' => $live === null ? $this->meetings->latestClosed($organization) : null,
            'toSign' => $this->minutes->awaiting($organization, $this->getAuthedUser()),
            'protocols' => $this->minutes->frozen($organization),
        ]);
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
        return $this->minutes->findReadable($organization, $id, $this->getAuthedUser()) ?? throw $this->createNotFoundException('No minutes to read here.');
    }

    #[Route('/assembly/presence', name: 'app_association_assembly_presence', methods: ['POST'])]
    public function presence(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('association_assembly_presence', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $voter = $this->liveVoter();
        $done = $request->request->get('presence') === Presence::Online->value
            ? $this->meetings->checkIn($voter, Presence::Online, $this->getAuthedUser())
            : $voter->getPresence() === Presence::Online && $this->meetings->checkOut($voter);
        if (!$done) {
            $this->addFlash('error', 'association_membership.presence_refused');
        }

        return $this->redirectToRoute('app_association_assembly');
    }

    #[Route('/assembly/vote/{resolution}', name: 'app_association_assembly_vote', requirements: ['resolution' => '\d+'], methods: ['POST'])]
    public function vote(Request $request, int $resolution): Response
    {
        if (!$this->isCsrfTokenValid('association_assembly_vote' . $resolution, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $voter = $this->liveVoter();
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

        return $this->redirectToRoute('app_association_assembly');
    }

    private function liveVoter(): Elector
    {
        [$organization, $member] = $this->viewer(true);
        $live = $this->meetings->live($organization);
        $voter = $live === null || $member === null ? null : $this->meetings->voterFor($live, $member);
        if ($voter === null) {
            throw $this->createNotFoundException('No vote in an open meeting for this account.');
        }

        return $voter;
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
