<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Enum\UserStatus;
use App\Filter\Member\MemberFilterService;
use DateTimeImmutable;
use Plugin\Association\Entity\Bulletin;
use Plugin\Association\Entity\Bylaws;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Timeline\Collector;
use Plugin\Association\Timeline\Entry;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

readonly class OverviewService
{
    private const array PAGES = [
        'app_association' => ['association_membership.menu_overview', false],
        'app_association_membership' => ['association_membership.menu_membership', false],
        'app_association_payments' => ['association_membership.menu_payments', false],
        'app_association_news' => ['association_membership.menu_news', true],
        'app_association_assembly' => ['association_membership.menu_assembly', true],
        'app_association_board' => ['association_membership.menu_board_page', true],
        'app_association_motions' => ['association_membership.menu_motions', true],
        'app_association_members' => ['association_membership.menu_members', true],
        'app_association_club' => ['association_membership.menu_club', false],
        'app_association_privacy' => ['association_membership.menu_privacy', false],
    ];

    private const array BOARD_PAGES = [
        'app_admin_association_register' => 'association_membership.link_admin_register',
        'app_admin_association_offices' => 'association_membership.link_admin_offices',
        'app_admin_association_bulletins' => 'association_membership.link_admin_bulletins',
        'app_admin_association_assemblies' => 'association_membership.link_admin_assemblies',
        'app_admin_association_motions' => 'association_membership.link_admin_motions',
    ];

    public function __construct(
        private BylawsService $bylaws,
        private Collector $timeline,
        private MemberFilterService $memberFilter,
        private AuthorizationCheckerInterface $authorization,
        private PrivacyService $privacy,
        private OfficeService $offices,
        private UrlGeneratorInterface $urlGenerator,
    ) {}

    public function isBoard(): bool
    {
        return $this->authorization->isGranted(RegisterChecker::READ_ATTRIBUTE);
    }

    public function seesMembersArea(?Member $linked, DateTimeImmutable $today): bool
    {
        return $this->isBoard() || $linked !== null && !$linked->isFormer($today);
    }

    public function seesBoardPage(Organization $organization, ?Member $linked, DateTimeImmutable $today): bool
    {
        return $linked !== null && in_array($linked, $this->offices->boardMembersOn($organization, $today), true);
    }

    public function seesBoardRecords(Organization $organization, ?Member $linked, DateTimeImmutable $today): bool
    {
        return $this->isBoard() || $this->seesBoardPage($organization, $linked, $today);
    }

    /**
     * @return list<array{label: ?string, entries: list<array{label: string, url: string, active: bool}>}>
     */
    public function menu(Organization $organization, ?Member $linked, DateTimeImmutable $today, string $active): array
    {
        $membersArea = $this->seesMembersArea($linked, $today);
        $hasNotice = $this->privacy->latest($organization) !== null;
        $boardPage = $this->seesBoardPage($organization, $linked, $today);
        $entries = [];
        foreach (self::PAGES as $route => [$label, $membersOnly]) {
            $noPayments = $route === 'app_association_payments' && $linked === null;
            $hidden = $route === 'app_association_privacy' && !$hasNotice || $route === 'app_association_board' && !$boardPage || $noPayments;
            if ($membersOnly && !$membersArea || $hidden) {
                continue;
            }
            $entries[] = ['label' => $label, 'url' => $this->urlGenerator->generate($route), 'active' => $route === $active];
        }
        $groups = [['label' => null, 'entries' => $entries]];
        if ($this->isBoard()) {
            $board = [];
            foreach (self::BOARD_PAGES as $route => $label) {
                $board[] = ['label' => $label, 'url' => $this->urlGenerator->generate($route), 'active' => false];
            }
            $groups[] = ['label' => 'association_membership.menu_board', 'entries' => $board];
        }

        return $groups;
    }

    /**
     * @return array{inForce: ?Bylaws, pending: ?Bylaws}
     */
    public function bylaws(Organization $organization, DateTimeImmutable $today): array
    {
        $inForce = $this->bylaws->inForceOn($organization, $today);
        $pending = null;
        foreach ($this->bylaws->versions($organization) as $version) {
            $isNewer = $inForce === null || $version->getAdoptedOn() > $inForce->getAdoptedOn();
            if ($version->getInForceOn() === null && $isNewer) {
                $pending = $version;
                break;
            }
        }

        return ['inForce' => $inForce, 'pending' => $pending];
    }

    public function parametersInForce(Organization $organization, DateTimeImmutable $today): ?Parameters
    {
        $inForce = $this->bylaws->inForceOn($organization, $today);

        return $inForce === null ? null : $this->bylaws->parametersOf($inForce);
    }

    /**
     * @param list<Member> $current
     * @return array{members: int, joinedThisYear: int, byType: list<array{name: ?string, count: int}>}
     */
    public function figures(array $current, DateTimeImmutable $today): array
    {
        $year = $today->format('Y');
        $joined = 0;
        $byType = [];
        foreach ($current as $member) {
            if ($member->getJoinedOn()->format('Y') === $year) {
                ++$joined;
            }
            $name = $member->getMembershipType()?->getName();
            $byType[$name ?? ''] ??= ['name' => $name, 'count' => 0];
            ++$byType[$name ?? '']['count'];
        }
        $byType = array_values($byType);
        usort($byType, static fn(array $a, array $b): int => [$b['count'], (string) $a['name']] <=> [$a['count'], (string) $b['name']]);

        return ['members' => count($current), 'joinedThisYear' => $joined, 'byType' => $byType];
    }

    /**
     * @param list<Member> $current
     * @return array{listed: list<array{member: Member, profileId: ?int}>, unlisted: int}
     */
    public function directory(array $current): array
    {
        $listed = [];
        foreach ($current as $member) {
            if ($member->isListed()) {
                $listed[] = ['member' => $member, 'profileId' => $this->profileId($member)];
            }
        }
        usort(
            $listed,
            static fn(array $a, array $b): int => (
                [mb_strtolower($a['member']->getLastName()), mb_strtolower($a['member']->getFirstName())] <=> [
                    mb_strtolower($b['member']->getLastName()),
                    mb_strtolower($b['member']->getFirstName()),
                ]
            ),
        );

        return ['listed' => $listed, 'unlisted' => count($current) - count($listed)];
    }

    /**
     * @return list<Entry>
     */
    public function timeline(Organization $organization, DateTimeImmutable $today, ?Bulletin $shownAbove): array
    {
        $entries = [];
        foreach ($this->timeline->collect($organization, $today) as $entry) {
            if ($shownAbove === null || $entry->bulletin !== $shownAbove) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    private function profileId(Member $member): ?int
    {
        $user = $member->getUser();
        if ($user === null || $user->getStatus() !== UserStatus::Active) {
            return null;
        }
        $userId = (int) $user->getId();

        return $this->memberFilter->isMemberAccessible($userId) ? $userId : null;
    }
}
