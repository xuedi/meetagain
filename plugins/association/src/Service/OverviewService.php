<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Enum\UserStatus;
use App\Filter\Member\MemberFilterService;
use DateTimeImmutable;
use Plugin\Association\Entity\Bulletin;
use Plugin\Association\Entity\Bylaws;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Timeline\Collector;
use Plugin\Association\Timeline\Entry;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

readonly class OverviewService
{
    public function __construct(
        private BylawsService $bylaws,
        private Collector $timeline,
        private MemberFilterService $memberFilter,
        private AuthorizationCheckerInterface $authorization,
    ) {}

    public function isBoard(): bool
    {
        return $this->authorization->isGranted(RegisterChecker::READ_ATTRIBUTE);
    }

    public function seesMembersArea(?Member $linked, DateTimeImmutable $today): bool
    {
        return $this->isBoard() || $linked !== null && !$linked->isFormer($today);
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
