<?php declare(strict_types=1);

namespace Plugin\Association\Controller;

use App\Controller\AbstractController;
use DateTimeImmutable;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Service\AssemblyService;
use Plugin\Association\Service\BulletinService;
use Plugin\Association\Service\MotionService;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\OverviewService;
use Plugin\Association\Service\RegisterService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/association')]
#[IsGranted('ROLE_USER')]
final class MembersAreaController extends AbstractController
{
    public function __construct(
        private readonly OrganizationService $organizations,
        private readonly RegisterService $register,
        private readonly OverviewService $overview,
        private readonly BulletinService $bulletins,
        private readonly AssemblyService $assemblies,
        private readonly OfficeService $offices,
        private readonly MotionService $motions,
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

        return $this->page('assembly', 'app_association_assembly', $organization, $member, $today, [
            'assembly' => $this->assemblies->nextConvened($organization),
            'window' => $this->motions->window($organization),
            'parameters' => $this->overview->parametersInForce($organization, $today),
            'isBoard' => $this->overview->isBoard(),
        ]);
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
