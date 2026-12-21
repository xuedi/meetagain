<?php declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Activity\ActivityService;
use App\Activity\Messages\PasswordReset;
use App\Activity\Messages\PasswordResetRequest;
use App\Emails\Types\PasswordResetEmail;
use App\Entity\User;
use App\Enum\UserStatus;
use App\Repository\UserRepository;
use App\Service\Member\PasswordResetService;
use App\Service\Member\UserService;
use Doctrine\ORM\EntityManagerInterface;
use Module\Email\Contract\BlocklistInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AllowMockObjectsWithoutExpectations]
class PasswordResetServiceTest extends TestCase
{
    private function createService(
        ?UserRepository $userRepo = null,
        ?EntityManagerInterface $em = null,
        ?UserPasswordHasherInterface $hasher = null,
        ?ActivityService $activityService = null,
        ?PasswordResetEmail $passwordResetEmail = null,
        ?BlocklistInterface $blocklist = null,
        ?LoggerInterface $logger = null,
        ?UserService $userService = null,
    ): PasswordResetService {
        return new PasswordResetService(
            $userRepo ?? $this->claimingRepository(),
            $em ?? $this->transactionalEntityManager(),
            $hasher ?? $this->createStub(UserPasswordHasherInterface::class),
            $activityService ?? $this->createStub(ActivityService::class),
            $passwordResetEmail ?? $this->createStub(PasswordResetEmail::class),
            $blocklist ?? $this->createStub(BlocklistInterface::class),
            $logger ?? new NullLogger(),
            $userService ?? $this->createStub(UserService::class),
            [],
        );
    }

    public function testRequestResetReturnsNullWhenUserNotFound(): void
    {
        $userRepoStub = $this->createStub(UserRepository::class);
        $userRepoStub->method('findOneBy')->willReturn(null);

        $service = $this->createService(userRepo: $userRepoStub);

        $result = $service->requestReset('unknown@example.com');

        static::assertNull($result);
    }

    public function testRequestResetSetsRegcodeAndPersistsUser(): void
    {
        $user = new User();
        $user->setStatus(UserStatus::Active);
        $user->setEmail('test@example.com');

        $userRepoStub = $this->createStub(UserRepository::class);
        $userRepoStub->method('findOneBy')->willReturn($user);

        $emMock = $this->createMock(EntityManagerInterface::class);
        $emMock->expects($this->once())->method('persist')->with($user);
        $emMock->expects($this->once())->method('flush');

        $service = $this->createService(userRepo: $userRepoStub, em: $emMock);

        $result = $service->requestReset('test@example.com');

        static::assertSame($user, $result);
        static::assertNotNull($user->getRegcode());
        static::assertSame(64, strlen($user->getRegcode())); // bin2hex(random_bytes(32)) is 64 chars
    }

    public function testRequestResetLogsActivityAndSendsEmail(): void
    {
        $user = new User();
        $user->setStatus(UserStatus::Active);
        $user->setEmail('test@example.com');

        $userRepoStub = $this->createStub(UserRepository::class);
        $userRepoStub->method('findOneBy')->willReturn($user);

        $activityMock = $this->createMock(ActivityService::class);
        $activityMock->expects($this->once())->method('log')->with(PasswordResetRequest::TYPE, $user);

        $emailMock = $this->createMock(PasswordResetEmail::class);
        $emailMock->expects($this->once())->method('send')->with(['user' => $user]);

        $service = $this->createService(userRepo: $userRepoStub, activityService: $activityMock, passwordResetEmail: $emailMock);

        $service->requestReset('test@example.com');
    }

    public function testFindUserByResetCodeReturnsUser(): void
    {
        $user = new User();
        $user->setStatus(UserStatus::Active);
        $user->setRegcode('abc123');

        $userRepoStub = $this->createStub(UserRepository::class);
        $userRepoStub->method('findOneBy')->willReturn($user);

        $service = $this->createService(userRepo: $userRepoStub);

        $result = $service->findUserByResetCode('abc123');

        static::assertSame($user, $result);
    }

    public function testFindUserByResetCodeReturnsNullWhenNotFound(): void
    {
        $userRepoStub = $this->createStub(UserRepository::class);
        $userRepoStub->method('findOneBy')->willReturn(null);

        $service = $this->createService(userRepo: $userRepoStub);

        $result = $service->findUserByResetCode('invalid-code');

        static::assertNull($result);
    }

    public function testAResetCodeCanBeUsedOnlyOnce(): void
    {
        // Arrange
        $user = new User();
        $user->setStatus(UserStatus::Active);
        $user->setPassword('old-hashed-password');
        $userRepo = $this->createStub(UserRepository::class);
        $userRepo->method('consumeRegcode')->willReturnOnConsecutiveCalls(true, false);
        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturnOnConsecutiveCalls('first-hash', 'second-hash');
        $service = $this->createService(userRepo: $userRepo, hasher: $hasher);

        // Act
        $first = $service->resetPassword($user, 'abc123', 'newPassword123');
        $second = $service->resetPassword($user, 'abc123', 'otherPassword123');

        // Assert
        static::assertTrue($first);
        static::assertFalse($second);
        static::assertSame('first-hash', $user->getPassword());
    }

    public function testAResetConfirmsAnUnconfirmedAccountWithTheClaimInsideTheConfirmation(): void
    {
        // Arrange
        $user = new User();
        $user->setStatus(UserStatus::Registered);
        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturn('new-hash');
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('wrapInTransaction');
        $userService = $this->createMock(UserService::class);
        $userService
            ->expects($this->once())
            ->method('confirmRegistration')
            ->willReturnCallback(static fn(User $confirmed, callable $claim): bool => $confirmed === $user && $claim());
        $service = $this->createService(em: $em, hasher: $hasher, userService: $userService);

        // Act
        $reset = $service->resetPassword($user, 'abc123', 'newPassword123');

        // Assert
        static::assertTrue($reset);
        static::assertSame('new-hash', $user->getPassword());
    }

    public function testAResetLeavesAConfirmedAccountsStatusAlone(): void
    {
        // Arrange
        $user = new User();
        $user->setStatus(UserStatus::Active);
        $userService = $this->createMock(UserService::class);
        $userService->expects($this->never())->method('confirmRegistration');
        $service = $this->createService(userService: $userService);

        // Act
        $reset = $service->resetPassword($user, 'abc123', 'newPassword123');

        // Assert
        static::assertTrue($reset);
        static::assertSame(UserStatus::Active, $user->getStatus());
    }

    public function testAnAlreadyUsedCodeSetsNoPasswordAndLogsNothing(): void
    {
        // Arrange
        $user = new User();
        $user->setStatus(UserStatus::Registered);
        $user->setPassword('old-hash');
        $userRepo = $this->createStub(UserRepository::class);
        $userRepo->method('consumeRegcode')->willReturn(false);
        $userService = $this->createStub(UserService::class);
        $userService->method('confirmRegistration')->willReturnCallback(static fn(User $confirmed, callable $claim): bool => $claim());
        $activity = $this->createMock(ActivityService::class);
        $activity->expects($this->never())->method('log');
        $service = $this->createService(userRepo: $userRepo, activityService: $activity, userService: $userService);

        // Act
        $reset = $service->resetPassword($user, 'abc123', 'newPassword123');

        // Assert
        static::assertFalse($reset);
        static::assertSame('old-hash', $user->getPassword());
    }

    public function testResetPasswordHashesPasswordAndClearsRegcode(): void
    {
        $user = new User();
        $user->setStatus(UserStatus::Active);
        $user->setRegcode('abc123');
        $user->setPassword('old-hashed-password');

        $hasherMock = $this->createMock(UserPasswordHasherInterface::class);
        $hasherMock->expects($this->once())->method('hashPassword')->with($user, 'newPassword123')->willReturn('new-hashed-password');

        $emMock = $this->transactionalEntityManager();
        $emMock->expects($this->once())->method('persist')->with($user);
        $emMock->expects($this->once())->method('flush');

        $service = $this->createService(em: $emMock, hasher: $hasherMock);

        static::assertTrue($service->resetPassword($user, 'abc123', 'newPassword123'));

        static::assertSame('new-hashed-password', $user->getPassword());
        static::assertNull($user->getRegcode());
    }

    public function testResetPasswordLogsActivity(): void
    {
        $user = new User();
        $user->setStatus(UserStatus::Active);

        $hasherStub = $this->createStub(UserPasswordHasherInterface::class);
        $hasherStub->method('hashPassword')->willReturn('hashed');

        $activityMock = $this->createMock(ActivityService::class);
        $activityMock->expects($this->once())->method('log')->with(PasswordReset::TYPE, $user);

        $service = $this->createService(hasher: $hasherStub, activityService: $activityMock);

        static::assertTrue($service->resetPassword($user, 'abc123', 'newPassword'));
    }

    public function testRequestResetReturnsNullWhenEmailBlocklisted(): void
    {
        $blocklistStub = $this->createStub(BlocklistInterface::class);
        $blocklistStub->method('isBlocked')->willReturn(true);

        $userRepoMock = $this->createMock(UserRepository::class);
        $userRepoMock->expects($this->never())->method('findOneBy');

        $emailMock = $this->createMock(PasswordResetEmail::class);
        $emailMock->expects($this->never())->method('send');

        $service = $this->createService(userRepo: $userRepoMock, passwordResetEmail: $emailMock, blocklist: $blocklistStub);

        static::assertNull($service->requestReset('blocked@example.com'));
    }

    public function testABlocklistRefusalNeverLogsTheAddress(): void
    {
        $blocklistStub = $this->createStub(BlocklistInterface::class);
        $blocklistStub->method('isBlocked')->willReturn(true);

        $user = new User();
        $user->setEmail('blocked@example.com');

        $loggerMock = $this->createMock(LoggerInterface::class);
        $loggerMock
            ->expects($this->exactly(2))
            ->method('info')
            ->willReturnCallback(function (string $message, array $context): void {
                $this->assertStringNotContainsString('@', $message);
                $this->assertArrayNotHasKey('email', $context);
            });

        $service = $this->createService(blocklist: $blocklistStub, logger: $loggerMock);

        static::assertNull($service->requestReset('blocked@example.com'));
        static::assertFalse($service->resetPassword($user, 'abc123', 'newPassword'));
    }

    public function testResetPasswordReturnsFalseAndDoesNotPersistWhenBlocklisted(): void
    {
        $user = new User();
        $user->setEmail('blocked@example.com');
        $user->setPassword('old-hashed-password');

        $blocklistStub = $this->createStub(BlocklistInterface::class);
        $blocklistStub->method('isBlocked')->willReturn(true);

        $emMock = $this->createMock(EntityManagerInterface::class);
        $emMock->expects($this->never())->method('wrapInTransaction');
        $emMock->expects($this->never())->method('persist');
        $emMock->expects($this->never())->method('flush');

        $hasherMock = $this->createMock(UserPasswordHasherInterface::class);
        $hasherMock->expects($this->never())->method('hashPassword');

        $activityMock = $this->createMock(ActivityService::class);
        $activityMock->expects($this->never())->method('log');

        $service = $this->createService(em: $emMock, hasher: $hasherMock, activityService: $activityMock, blocklist: $blocklistStub);

        static::assertFalse($service->resetPassword($user, 'abc123', 'newPassword'));
        static::assertSame('old-hashed-password', $user->getPassword());
    }

    private function claimingRepository(): UserRepository
    {
        $userRepo = $this->createStub(UserRepository::class);
        $userRepo
            ->method('consumeRegcode')
            ->willReturnCallback(static function (User $user): bool {
                $user->setRegcode(null);
                $user->setRegcodeExpiresAt(null);

                return true;
            });

        return $userRepo;
    }

    private function transactionalEntityManager(): EntityManagerInterface&MockObject
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(static fn(callable $func): mixed => $func());

        return $em;
    }
}
