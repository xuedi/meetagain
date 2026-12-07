<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Service;

use App\Entity\User;
use App\Enum\UserStatus;
use App\Filter\Member\MemberFilterService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\Bylaws;
use Plugin\Association\Entity\ExitReason;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\MembershipType;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\PrivacyNotice;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Jurisdiction\Representation;
use Plugin\Association\Service\BylawsService;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Service\OverviewService;
use Plugin\Association\Service\PrivacyService;
use Plugin\Association\Timeline\Collector;
use ReflectionProperty;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

class OverviewServiceTest extends TestCase
{
    private const string TODAY = '2026-11-30';

    private Organization $organization;

    protected function setUp(): void
    {
        $this->organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
    }

    /** @return iterable<string, array{bool, ?string, bool}> */
    public static function audienceProvider(): iterable
    {
        yield 'the board sees it without an entry' => [true, null, true];
        yield 'an active linked member sees it' => [false, 'active', true];
        yield 'a linked member who is leaving still sees it' => [false, 'leaving', true];
        yield 'a former member does not' => [false, 'former', false];
        yield 'an account without an entry does not' => [false, null, false];
    }

    #[DataProvider('audienceProvider')]
    public function testTheMembersAreaIsForTheBoardAndCurrentLinkedMembers(bool $board, ?string $state, bool $expected): void
    {
        // Arrange
        $member = $state === null ? null : $this->member(1, 'Erika', 'Muster', '2020-01-01');
        if ($state === 'leaving') {
            $member?->recordNotice(new DateTimeImmutable('2026-10-01'), new DateTimeImmutable('2026-12-31'));
        }
        if ($state === 'former') {
            $member?->recordExit(new DateTimeImmutable('2026-06-30'), ExitReason::Other);
        }

        // Act
        $sees = $this->service(board: $board)->seesMembersArea($member, new DateTimeImmutable(self::TODAY));

        // Assert
        static::assertSame($expected, $sees);
    }

    public function testTheMenuLeavesOutMemberPagesAndAMissingNoticeForAnAccountWithoutAnEntry(): void
    {
        // Arrange
        $service = $this->service();

        // Act
        $menu = $service->menu($this->organization, null, new DateTimeImmutable(self::TODAY), 'app_association_club');

        // Assert
        static::assertCount(1, $menu);
        static::assertSame(
            [
                ['/app_association',            false],
                ['/app_association_membership', false],
                ['/app_association_club',       true],
            ],
            array_map(static fn(array $entry): array => [$entry['url'], $entry['active']], $menu[0]['entries']),
        );
    }

    public function testTheBoardGetsEveryPageAndItsOwnGroup(): void
    {
        // Arrange
        $service = $this->service(board: true, notice: true);

        // Act
        $menu = $service->menu($this->organization, null, new DateTimeImmutable(self::TODAY), 'app_association');

        // Assert
        static::assertCount(8, $menu[0]['entries']);
        static::assertSame('association_membership.menu_board', $menu[1]['label']);
        static::assertCount(5, $menu[1]['entries']);
    }

    public function testFiguresCountMembersJoinersAndTypes(): void
    {
        // Arrange
        $adults = $this->type('Erwachsene');
        $current = [
            $this->member(1, 'A', 'A', '2010-01-01', $adults),
            $this->member(2, 'B', 'B', '2026-02-01', $adults),
            $this->member(3, 'C', 'C', '2026-09-01'),
        ];

        // Act
        $figures = $this->service()->figures($current, new DateTimeImmutable(self::TODAY));

        // Assert
        static::assertSame(
            [
                'members' => 3,
                'joinedThisYear' => 2,
                'byType' => [['name' => 'Erwachsene', 'count' => 2], ['name' => null, 'count' => 1]],
            ],
            $figures,
        );
    }

    public function testTheDirectoryListsOnlyConsentingMembersByLastName(): void
    {
        // Arrange
        $zander = $this->member(1, 'Zoe', 'Zander', '2020-01-01', listed: true);
        $adams = $this->member(2, 'Ada', 'adams', '2020-01-01', listed: true, account: 41);
        $hidden = $this->member(3, 'Hal', 'Hidden', '2020-01-01');

        // Act
        $directory = $this->service(accessible: [41])->directory([$zander, $hidden, $adams]);

        // Assert
        static::assertSame([$adams, $zander], array_column($directory['listed'], 'member'));
        static::assertSame([41, null], array_column($directory['listed'], 'profileId'));
        static::assertSame(1, $directory['unlisted']);
    }

    public function testAProfileOutsideTheMemberFilterIsNotLinked(): void
    {
        // Arrange
        $member = $this->member(1, 'Ada', 'Adams', '2020-01-01', listed: true, account: 41);

        // Act
        $directory = $this->service(accessible: [])->directory([$member]);

        // Assert
        static::assertNull($directory['listed'][0]['profileId']);
    }

    public function testNewerAdoptedBylawsWithoutAnInForceDateArePending(): void
    {
        // Arrange
        $inForce = $this->bylaws('2021-03-19', '2021-06-14');
        $pending = $this->bylaws('2026-03-20', null);
        $stale = $this->bylaws('2019-01-01', null);

        // Act
        $bylaws = $this->service(versions: [$pending, $inForce, $stale], inForce: $inForce)->bylaws($this->organization, new DateTimeImmutable(self::TODAY));

        // Assert
        static::assertSame(['inForce' => $inForce, 'pending' => $pending], $bylaws);
    }

    /**
     * @param list<int> $accessible
     * @param list<Bylaws> $versions
     */
    private function service(bool $board = false, array $accessible = [], array $versions = [], ?Bylaws $inForce = null, bool $notice = false): OverviewService
    {
        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturn($board);
        $memberFilter = $this->createStub(MemberFilterService::class);
        $memberFilter->method('isMemberAccessible')->willReturnCallback(static fn(int $id): bool => in_array($id, $accessible, true));
        $bylaws = $this->createStub(BylawsService::class);
        $bylaws->method('versions')->willReturn($versions);
        $bylaws->method('inForceOn')->willReturn($inForce);

        $privacy = $this->createStub(PrivacyService::class);
        $privacy->method('latest')->willReturn($notice ? $this->createStub(PrivacyNotice::class) : null);
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn(string $route): string => '/' . $route);
        $offices = $this->createStub(OfficeService::class);
        $offices->method('boardMembersOn')->willReturn([]);

        return new OverviewService($bylaws, new Collector([]), $memberFilter, $authorization, $privacy, $offices, $urls);
    }

    private function member(
        int $number,
        string $first,
        string $last,
        string $joinedOn,
        ?MembershipType $type = null,
        bool $listed = false,
        ?int $account = null,
    ): Member {
        $member = new Member($this->organization, $number, new DateTimeImmutable('2020-01-01'));
        $member->setFirstName($first);
        $member->setLastName($last);
        $member->setJoinedOn(new DateTimeImmutable($joinedOn));
        $member->setMembershipType($type);
        $member->setListingConsentOn($listed ? new DateTimeImmutable('2026-03-20') : null);
        if ($account !== null) {
            $user = new User();
            new ReflectionProperty(User::class, 'id')->setValue($user, $account);
            $user->setStatus(UserStatus::Active);
            $member->setUser($user);
        }

        return $member;
    }

    private function type(string $name): MembershipType
    {
        $type = new MembershipType($this->organization, new DateTimeImmutable('2020-01-01'));
        $type->setName($name);

        return $type;
    }

    private function bylaws(string $adoptedOn, ?string $inForceOn): Bylaws
    {
        $version = new Bylaws($this->organization, new Parameters(0, false, 1, 1, Representation::Majority, 2, false), new DateTimeImmutable($adoptedOn));
        $version->setInForceOn($inForceOn === null ? null : new DateTimeImmutable($inForceOn));

        return $version;
    }
}
