<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Service;

use App\Activity\ActivityService;
use App\Filter\Member\MemberFilterService;
use Closure;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Service\BylawsService;
use Plugin\Association\Service\RegisterService;
use ReflectionProperty;
use Symfony\Component\Clock\MockClock;

class RegisterServiceTest extends TestCase
{
    /** @return iterable<string, array{Closure(Member, Member): list<Member>, string}> */
    public static function payerProvider(): iterable
    {
        yield 'a member paying for themselves' => [
            static function (Member $member): array {
                $member->setPayer($member);

                return [];
            },
            'association_admin_register.violation_payer_self',
        ];
        yield 'a payer from another association' => [
            static function (Member $member): array {
                $member->setPayer(new Member(new Organization('8', new DateTimeImmutable('2020-01-01')), 3, new DateTimeImmutable('2024-01-01')));

                return [];
            },
            'association_admin_register.violation_payer_elsewhere',
        ];
        yield 'a payer who is paid for' => [
            static function (Member $member, Member $payer): array {
                $member->setPayer($payer);
                $payer->setPayer(new Member($member->getOrganization(), 4, new DateTimeImmutable('2024-01-01')));

                return [];
            },
            'association_admin_register.violation_payer_chain',
        ];
        yield 'a member who pays for others' => [
            static function (Member $member, Member $payer): array {
                $member->setPayer($payer);

                return [new Member($member->getOrganization(), 5, new DateTimeImmutable('2024-01-01'))];
            },
            'association_admin_register.violation_payer_chain',
        ];
    }

    /**
     * @param Closure(Member, Member): list<Member> $arrange
     */
    #[DataProvider('payerProvider')]
    public function testAPayerMustBeAnotherMemberOfTheSameAssociationWithoutAPayerOfTheirOwn(Closure $arrange, string $expected): void
    {
        // Arrange
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $member = $this->member($organization, 1, 1);
        $service = $this->service($arrange($member, $this->member($organization, 2, 2)));

        // Act
        $violations = $service->violations($member);

        // Assert
        static::assertSame([$expected], array_map(static fn($violation): string => $violation->getMessage(), $violations));
    }

    public function testAMemberNumberHeldByAnotherMemberIsRefused(): void
    {
        // Arrange
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $member = $this->member($organization, 1, 12);
        $members = $this->createStub(MemberRepository::class);
        $members->method('findOneByNumber')->willReturn($this->member($organization, 2, 12));
        $members->method('findPayees')->willReturn([]);
        $service = $this->service([], $members);

        // Act
        $violations = $service->violations($member);

        // Assert
        static::assertSame(
            ['association_admin_register.violation_number_taken'],
            array_map(static fn($violation): string => $violation->getMessage(), $violations),
        );
    }

    public function testLeavingAndFormerAreReadFromTheExitDateAgainstToday(): void
    {
        // Arrange
        $member = $this->member(new Organization('7', new DateTimeImmutable('2020-01-01')), 1, 1);
        $member->recordNotice(new DateTimeImmutable('2026-09-30'), new DateTimeImmutable('2026-12-31'));

        // Act
        $onTheLastDay = [$member->isLeaving(new DateTimeImmutable('2026-12-31 23:00')), $member->isFormer(new DateTimeImmutable('2026-12-31 23:00'))];
        $theDayAfter = [$member->isLeaving(new DateTimeImmutable('2027-01-01')), $member->isFormer(new DateTimeImmutable('2027-01-01'))];

        // Assert
        static::assertSame([true, false], $onTheLastDay);
        static::assertSame([false, true], $theDayAfter);
    }

    /**
     * @param list<Member> $payees
     */
    private function service(array $payees, ?MemberRepository $members = null): RegisterService
    {
        if ($members === null) {
            $members = $this->createStub(MemberRepository::class);
            $members->method('findOneByNumber')->willReturn(null);
            $members->method('findPayees')->willReturn($payees);
        }

        return new RegisterService(
            $members,
            $this->createStub(BylawsService::class),
            $this->createStub(MemberFilterService::class),
            $this->createStub(ActivityService::class),
            $this->createStub(EntityManagerInterface::class),
            new MockClock('2026-11-30'),
        );
    }

    private function member(Organization $organization, int $id, int $number): Member
    {
        $member = new Member($organization, $number, new DateTimeImmutable('2024-01-01'));
        new ReflectionProperty(Member::class, 'id')->setValue($member, $id);

        return $member;
    }
}
