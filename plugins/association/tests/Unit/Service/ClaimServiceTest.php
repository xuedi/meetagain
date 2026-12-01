<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Service;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\Claim;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\ClaimRepository;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Service\ClaimService;
use Plugin\Association\Service\RegisterService;
use ReflectionProperty;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\String\UnicodeString;

class ClaimServiceTest extends TestCase
{
    private const string NOW = '2026-11-30 12:00';

    private Organization $organization;

    protected function setUp(): void
    {
        $this->organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
    }

    public function testCandidatesAreRankedByTheirReasonsAndANonMatchIsLeftOut(): void
    {
        // Arrange
        $fullMatch = $this->member(1, 3, 'Erika', 'Muster', 'erika@example.org');
        $lastNameOnly = $this->member(2, 5, 'Erik', 'Muster', null);
        $stranger = $this->member(3, 7, 'Hans', 'Meier', null);
        $claim = $this->claim('ÉRIKA ', 'muster', null, 'Erika@Example.org');
        $service = $this->service([$stranger, $lastNameOnly, $fullMatch]);

        // Act
        $candidates = $service->candidates($claim);

        // Assert
        static::assertSame(
            [[3, [RegisterService::REASON_NAME, RegisterService::REASON_EMAIL]], [5, [RegisterService::REASON_LAST_NAME]]],
            array_map(static fn(array $candidate): array => [$candidate['member']->getMemberNumber(), $candidate['reasons']], $candidates),
        );
    }

    public function testAMemberNumberIsAReasonOnItsOwn(): void
    {
        // Arrange
        $claim = $this->claim('Kim', 'Anders', 12, 'kim@example.org');
        $service = $this->service([$this->member(1, 12, 'Kimberly', 'Schulz', null)]);

        // Act
        $candidates = $service->candidates($claim);

        // Assert
        static::assertCount(1, $candidates);
        static::assertSame([RegisterService::REASON_NUMBER], $candidates[0]['reasons']);
    }

    public function testAnAccountThatCannotBeLinkedStoresNothing(): void
    {
        // Arrange
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');
        $register = $this->register();
        $register->method('isLinkable')->willReturn(false);
        $service = new ClaimService(
            $this->createStub(ClaimRepository::class),
            $this->createStub(MemberRepository::class),
            $register,
            $entityManager,
            new MockClock(self::NOW),
        );

        // Act
        $service->submit($this->organization, $this->user('a@example.org'), 'Erika', 'Muster', null, null);
    }

    public function testAnUnexpiredClaimBlocksASecondOne(): void
    {
        // Arrange
        $user = $this->user('a@example.org');
        $existing = new Claim($this->organization, $user, 'Erika', 'Muster', null, null, new DateTimeImmutable('2026-11-20'));
        $claims = $this->createStub(ClaimRepository::class);
        $claims->method('findOneForUser')->willReturn($existing);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');
        $service = new ClaimService($claims, $this->createStub(MemberRepository::class), $this->linkableRegister(), $entityManager, new MockClock(self::NOW));

        // Act
        $service->submit($this->organization, $user, 'Erika', 'Muster', null, null);
    }

    public function testAnExpiredClaimIsReplaced(): void
    {
        // Arrange
        $user = $this->user('a@example.org');
        $expired = new Claim($this->organization, $user, 'Erika', 'Muster', null, null, new DateTimeImmutable('2026-09-01'));
        $claims = $this->createStub(ClaimRepository::class);
        $claims->method('findOneForUser')->willReturn($expired);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('remove')->with($expired);
        $entityManager->expects($this->once())->method('persist')->with($this->isInstanceOf(Claim::class));
        $service = new ClaimService($claims, $this->createStub(MemberRepository::class), $this->linkableRegister(), $entityManager, new MockClock(self::NOW));

        // Act
        $service->submit($this->organization, $user, 'Erika', 'Muster', 3, '  ');
    }

    public function testAClaimIsOnlyDeletedWhenTheLinkSucceeds(): void
    {
        // Arrange
        $claim = $this->claim('Erika', 'Muster', null, 'a@example.org');
        $members = $this->createStub(MemberRepository::class);
        $members->method('findOneOfOrganization')->willReturn($this->member(1, 3, 'Erika', 'Muster', null));
        $register = $this->register();
        $register->method('today')->willReturn(new DateTimeImmutable('2026-11-30'));
        $register->method('link')->willReturn(false);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('remove');
        $service = new ClaimService($this->createStub(ClaimRepository::class), $members, $register, $entityManager, new MockClock(self::NOW));

        // Act
        $approved = $service->approve($claim, 1, null);

        // Assert
        static::assertFalse($approved);
    }

    /**
     * @param list<Member> $unlinked
     */
    private function service(array $unlinked): ClaimService
    {
        $members = $this->createStub(MemberRepository::class);
        $members->method('findUnlinkedCurrent')->willReturn($unlinked);
        $register = $this->register();
        $register->method('today')->willReturn(new DateTimeImmutable('2026-11-30'));

        return new ClaimService(
            $this->createStub(ClaimRepository::class),
            $members,
            $register,
            $this->createStub(EntityManagerInterface::class),
            new MockClock(self::NOW),
        );
    }

    private function register(): RegisterService
    {
        $register = $this->createStub(RegisterService::class);
        $register
            ->method('matchKey')
            ->willReturnCallback(static fn(string $value): string => new UnicodeString($value)->ascii()->lower()->collapseWhitespace()->trim()->toString());

        return $register;
    }

    private function linkableRegister(): RegisterService
    {
        $register = $this->register();
        $register->method('isLinkable')->willReturn(true);

        return $register;
    }

    private function claim(string $firstName, string $lastName, ?int $number, string $email): Claim
    {
        return new Claim($this->organization, $this->user($email), $firstName, $lastName, $number, null, new DateTimeImmutable('2026-11-29'));
    }

    private function member(int $id, int $number, string $firstName, string $lastName, ?string $email): Member
    {
        $member = new Member($this->organization, $number, new DateTimeImmutable('2024-01-01'));
        new ReflectionProperty(Member::class, 'id')->setValue($member, $id);
        $member->setFirstName($firstName);
        $member->setLastName($lastName);
        $member->setEmail($email);

        return $member;
    }

    private function user(string $email): User
    {
        $user = new User();
        $user->setEmail($email);

        return $user;
    }
}
