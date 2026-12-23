<?php declare(strict_types=1);

namespace Tests\Unit\Service\Member;

use App\Activity\ActivityService;
use App\Activity\Messages\AdminMemberApproved;
use App\Activity\Messages\AdminMemberDemoted;
use App\Activity\Messages\AdminMemberDenied;
use App\Activity\Messages\AdminMemberPromoted;
use App\Activity\Messages\AdminMemberRestricted;
use App\Activity\Messages\AdminMemberStatusChanged;
use App\Activity\Messages\AdminMemberUnrestricted;
use App\Activity\Messages\AdminMemberUnverified;
use App\Activity\Messages\AdminMemberVerified;
use App\Activity\Messages\RegistrationEmailConfirmed;
use App\Emails\Types\MemberRestrictedEmail;
use App\Emails\Types\WelcomeEmail;
use App\Entity\User;
use App\EntityActionDispatcher;
use App\Enum\EntityAction;
use App\Enum\UserRole;
use App\Enum\UserStatus;
use App\Moderation\SuspensionExpiry;
use App\Repository\UserRepository;
use App\Service\Config\ConfigService;
use App\Service\Member\ActionException;
use App\Service\Member\ActionFailure;
use App\Service\Member\DeletionBlock;
use App\Service\Member\DeletionBlockerInterface;
use App\Service\Member\RegistrationApprovalProviderInterface;
use App\Service\Member\UserService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Module\Task\Contract\TriggerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tests\Unit\Stubs\UserStub;

#[AllowMockObjectsWithoutExpectations]
class UserServiceTest extends TestCase
{
    private const int ACTOR_ID = 1;
    private const int TARGET_ID = 2;

    public function testChangeRolePromotesToAdmin(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::User);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('flush');

        $activity = $this->createMock(ActivityService::class);
        $activity->expects($this->once())->method('log')->with(AdminMemberPromoted::TYPE, $actor, [
            'user_id' => self::TARGET_ID,
        ]);

        $target->expects($this->once())->method('setRole')->with(UserRole::Admin);

        $subject = $this->makeService(em: $em, activityService: $activity);

        // Act
        $subject->changeRole($actor, $target, UserRole::Admin);
    }

    public function testChangeRoleDemotesToUser(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::Admin);

        $activity = $this->createMock(ActivityService::class);
        $activity->expects($this->once())->method('log')->with(AdminMemberDemoted::TYPE, $actor, [
            'user_id' => self::TARGET_ID,
        ]);

        $subject = $this->makeService(activityService: $activity);

        // Act
        $subject->changeRole($actor, $target, UserRole::User);
    }

    public function testChangeRoleNoOpWhenSameRole(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::Admin);

        $subject = $this->makeService();

        // Assert
        $this->expectException(ActionException::class);
        try {
            $subject->changeRole($actor, $target, UserRole::Admin);
        } catch (ActionException $e) {
            self::assertSame(ActionFailure::NoOp, $e->failure);
            throw $e;
        }
    }

    public function testChangeRoleSelfModificationThrows(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);

        $subject = $this->makeService();

        // Act + Assert
        $this->expectException(ActionException::class);
        try {
            $subject->changeRole($actor, $actor, UserRole::User);
        } catch (ActionException $e) {
            self::assertSame(ActionFailure::SelfModification, $e->failure);
            throw $e;
        }
    }

    public function testChangeRoleSystemUserThrows(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::System);

        $subject = $this->makeService();

        // Act + Assert
        $this->expectException(ActionException::class);
        try {
            $subject->changeRole($actor, $target, UserRole::User);
        } catch (ActionException $e) {
            self::assertSame(ActionFailure::SystemUser, $e->failure);
            throw $e;
        }
    }

    public function testToggleVerifiedFlipsToTrue(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::User);
        $target->method('isVerified')->willReturn(false);
        $target->expects($this->once())->method('setVerified')->with(true);

        $activity = $this->createMock(ActivityService::class);
        $activity->expects($this->once())->method('log')->with(AdminMemberVerified::TYPE, $actor, [
            'user_id' => self::TARGET_ID,
        ]);

        $subject = $this->makeService(activityService: $activity);

        // Act
        $result = $subject->toggleVerified($actor, $target);

        // Assert
        self::assertTrue($result);
    }

    public function testToggleVerifiedFlipsToFalse(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::User);
        $target->method('isVerified')->willReturn(true);
        $target->expects($this->once())->method('setVerified')->with(false);

        $activity = $this->createMock(ActivityService::class);
        $activity->expects($this->once())->method('log')->with(AdminMemberUnverified::TYPE, $actor, [
            'user_id' => self::TARGET_ID,
        ]);

        $subject = $this->makeService(activityService: $activity);

        // Act
        $result = $subject->toggleVerified($actor, $target);

        // Assert
        self::assertFalse($result);
    }

    public function testRestrictingStoresTheReasonAndMailsIt(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = new UserStub()
            ->setId(self::TARGET_ID)
            ->setRole(UserRole::User);
        $activity = $this->createMock(ActivityService::class);
        $activity->expects($this->once())->method('log')->with(AdminMemberRestricted::TYPE, $actor, [
            'user_id' => self::TARGET_ID,
        ]);
        $email = $this->createMock(MemberRestrictedEmail::class);
        $email->expects($this->once())->method('send')->with(['user' => $target, 'reason' => 'Rude comments']);

        // Act
        $this->makeService(activityService: $activity, restrictedEmail: $email)->restrict($actor, $target, '  Rude comments ');

        // Assert
        self::assertTrue($target->isRestricted());
        self::assertSame('Rude comments', $target->getRestrictionReason());
        self::assertNotNull($target->getRestrictedAt());
    }

    #[TestWith([UserRole::Admin, 'A reason', ActionFailure::AdminTarget])]
    #[TestWith([UserRole::User, '  ', ActionFailure::MissingReason])]
    public function testRestrictingIsRefused(UserRole $role, string $reason, ActionFailure $expected): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = new UserStub()
            ->setId(self::TARGET_ID)
            ->setRole($role);
        $failure = null;

        // Act
        try {
            $this->makeService()->restrict($actor, $target, $reason);
        } catch (ActionException $e) {
            $failure = $e->failure;
        }

        // Assert
        self::assertSame($expected, $failure);
        self::assertNotTrue($target->isRestricted());
    }

    public function testLiftingARestrictionClearsItsReason(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = new UserStub()
            ->setId(self::TARGET_ID)
            ->setRole(UserRole::User);
        $target->setRestricted(true)->setRestrictionReason('Rude comments')->setRestrictedAt(new DateTimeImmutable());
        $activity = $this->createMock(ActivityService::class);
        $activity->expects($this->once())->method('log')->with(AdminMemberUnrestricted::TYPE, $actor, [
            'user_id' => self::TARGET_ID,
        ]);

        // Act
        $this->makeService(activityService: $activity)->liftRestriction($actor, $target);

        // Assert
        self::assertFalse($target->isRestricted());
        self::assertNull($target->getRestrictionReason());
        self::assertNull($target->getRestrictedAt());
    }

    public function testTransitionStatusEmailVerifiedToActiveSendsWelcomeEmail(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::User, UserStatus::EmailVerified);
        $target->expects($this->once())->method('setStatus')->with(UserStatus::Active);

        $welcomeEmail = $this->createMock(WelcomeEmail::class);
        $welcomeEmail->expects($this->once())->method('send')->with(['user' => $target]);

        $activity = $this->createMock(ActivityService::class);
        $activity->expects($this->once())->method('log')->with(AdminMemberApproved::TYPE, $actor, [
            'user_id' => self::TARGET_ID,
        ]);

        $subject = $this->makeService(welcomeEmail: $welcomeEmail, activityService: $activity);

        // Act
        $subject->transitionStatus($actor, $target, UserStatus::Active);
    }

    public function testTransitionStatusToDeniedLogsDenied(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::User, UserStatus::EmailVerified);

        $welcomeEmail = $this->createMock(WelcomeEmail::class);
        $welcomeEmail->expects($this->never())->method('send');

        $activity = $this->createMock(ActivityService::class);
        $activity->expects($this->once())->method('log')->with(AdminMemberDenied::TYPE, $actor, [
            'user_id' => self::TARGET_ID,
        ]);

        $subject = $this->makeService(welcomeEmail: $welcomeEmail, activityService: $activity);

        // Act
        $subject->transitionStatus($actor, $target, UserStatus::Denied);
    }

    public function testTransitionStatusBlockUnblockLogsStatusChanged(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::User, UserStatus::Active);

        $activity = $this->createMock(ActivityService::class);
        $activity->expects($this->once())->method('log')->with(AdminMemberStatusChanged::TYPE, $actor, [
            'user_id' => self::TARGET_ID,
            'old' => UserStatus::Active->value,
            'new' => UserStatus::Blocked->value,
        ]);

        $subject = $this->makeService(activityService: $activity);

        // Act
        $subject->transitionStatus($actor, $target, UserStatus::Blocked);
    }

    public function testTransitionStatusToBlockedWithAnEndDateRecordsTheSuspension(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = new UserStub()
            ->setId(self::TARGET_ID)
            ->setStatus(UserStatus::Active);
        $until = new DateTimeImmutable('2026-10-16 12:00');

        $activity = $this->createMock(ActivityService::class);
        $activity->expects($this->once())->method('log')->with(AdminMemberStatusChanged::TYPE, $actor, [
            'user_id' => self::TARGET_ID,
            'old' => UserStatus::Active->value,
            'new' => UserStatus::Blocked->value,
            'until' => '2026-10-16 12:00',
        ]);
        $tasks = $this->createMock(TriggerInterface::class);
        $tasks->expects($this->once())->method('wakeAt')->with(SuspensionExpiry::IDENTIFIER, $until);
        $subject = $this->makeService(activityService: $activity, tasks: $tasks);

        // Act
        $subject->transitionStatus($actor, $target, UserStatus::Blocked, $until);

        // Assert
        static::assertSame(UserStatus::Blocked, $target->getStatus());
        static::assertSame($until, $target->getBlockedUntil());
    }

    public function testTransitionStatusOutOfBlockedClearsTheEndDate(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = new UserStub()
            ->setId(self::TARGET_ID)
            ->setStatus(UserStatus::Blocked)
            ->setBlockedUntil(new DateTimeImmutable('2026-10-16 12:00'));
        $tasks = $this->createMock(TriggerInterface::class);
        $tasks->expects($this->never())->method('wakeAt');
        $subject = $this->makeService(tasks: $tasks);

        // Act
        $subject->transitionStatus($actor, $target, UserStatus::Active);

        // Assert
        static::assertSame(UserStatus::Active, $target->getStatus());
        static::assertNull($target->getBlockedUntil());
    }

    public function testTransitionStatusInvalidTransitionThrows(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::User, UserStatus::Active);

        $subject = $this->makeService();

        // Act + Assert
        $this->expectException(ActionException::class);
        try {
            $subject->transitionStatus($actor, $target, UserStatus::Denied);
        } catch (ActionException $e) {
            self::assertSame(ActionFailure::InvalidStatusTransition, $e->failure);
            throw $e;
        }
    }

    public function testTransitionStatusNoOpWhenSameStatus(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::User, UserStatus::Active);

        $subject = $this->makeService();

        // Act + Assert
        $this->expectException(ActionException::class);
        try {
            $subject->transitionStatus($actor, $target, UserStatus::Active);
        } catch (ActionException $e) {
            self::assertSame(ActionFailure::NoOp, $e->failure);
            throw $e;
        }
    }

    public function testRequestDeletionSetsStatusAndDispatches(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::User, UserStatus::Active);
        $target->expects($this->once())->method('setStatus')->with(UserStatus::Deleted);

        $dispatcher = $this->createMock(EntityActionDispatcher::class);
        $dispatcher->expects($this->once())->method('dispatch')->with(EntityAction::DeleteUser, self::TARGET_ID);

        $activity = $this->createMock(ActivityService::class);
        $activity->expects($this->once())->method('log')->with(AdminMemberStatusChanged::TYPE, $actor, [
            'user_id' => self::TARGET_ID,
            'old' => UserStatus::Active->value,
            'new' => UserStatus::Deleted->value,
        ]);

        $subject = $this->makeService(dispatcher: $dispatcher, activityService: $activity);

        // Act
        $subject->requestDeletion($actor, $target);
    }

    public function testRequestDeletionNoOpWhenAlreadyDeleted(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::User, UserStatus::Deleted);

        $dispatcher = $this->createMock(EntityActionDispatcher::class);
        $dispatcher->expects($this->never())->method('dispatch');

        $subject = $this->makeService(dispatcher: $dispatcher);

        // Act + Assert
        $this->expectException(ActionException::class);
        try {
            $subject->requestDeletion($actor, $target);
        } catch (ActionException $e) {
            self::assertSame(ActionFailure::NoOp, $e->failure);
            throw $e;
        }
    }

    public function testRestoreSetsStatusToActive(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::User, UserStatus::Deleted);
        $target->expects($this->once())->method('setStatus')->with(UserStatus::Active);

        $dispatcher = $this->createMock(EntityActionDispatcher::class);
        $dispatcher->expects($this->never())->method('dispatch');

        $activity = $this->createMock(ActivityService::class);
        $activity->expects($this->once())->method('log')->with(AdminMemberStatusChanged::TYPE, $actor, [
            'user_id' => self::TARGET_ID,
            'old' => UserStatus::Deleted->value,
            'new' => UserStatus::Active->value,
        ]);

        $subject = $this->makeService(dispatcher: $dispatcher, activityService: $activity);

        // Act
        $subject->restore($actor, $target);
    }

    public function testRestoreNoOpWhenAlreadyActive(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::User, UserStatus::Active);

        $subject = $this->makeService();

        // Act + Assert
        $this->expectException(ActionException::class);
        try {
            $subject->restore($actor, $target);
        } catch (ActionException $e) {
            self::assertSame(ActionFailure::NoOp, $e->failure);
            throw $e;
        }
    }

    public function testRequestOwnDeletionStampsTheRequestAndDispatches(): void
    {
        // Arrange
        $user = $this->makeUser(self::TARGET_ID, UserRole::User, UserStatus::Active);
        $user->expects($this->once())->method('setStatus')->with(UserStatus::Deleted);
        $user
            ->expects($this->once())
            ->method('setDeletionRequestedAt')
            ->with($this->callback(static fn(?DateTimeImmutable $at): bool => $at?->format('Y-m-d H:i') === '2026-11-22 10:00'));
        $user->expects($this->once())->method('setRegcode')->with(null);

        $dispatcher = $this->createMock(EntityActionDispatcher::class);
        $dispatcher->expects($this->once())->method('dispatch')->with(EntityAction::DeleteUser, self::TARGET_ID);

        $subject = $this->makeService(dispatcher: $dispatcher);

        // Act
        $subject->requestOwnDeletion($user);
    }

    public function testABlockerRefusesTheDeletionWithItsReason(): void
    {
        // Arrange
        $user = $this->makeUser(self::TARGET_ID, UserRole::User, UserStatus::Active);
        $user->expects($this->never())->method('setStatus');
        $blocker = $this->createStub(DeletionBlockerInterface::class);
        $blocker->method('blockReason')->willReturn(new DeletionBlock('some.reason', 'some_route'));

        $subject = $this->makeService(deletionBlockers: [$blocker]);

        // Act
        $failure = null;
        try {
            $subject->requestOwnDeletion($user);
        } catch (ActionException $e) {
            $failure = $e;
        }

        // Assert
        self::assertSame(ActionFailure::DeletionBlocked, $failure?->failure);
        self::assertSame('some.reason', $failure?->getMessage());
    }

    public function testRequestOwnDeletionRefusesASystemUser(): void
    {
        // Arrange
        $user = $this->makeUser(self::TARGET_ID, UserRole::System, UserStatus::Active);
        $subject = $this->makeService();

        // Act + Assert
        $this->expectExceptionObject(ActionException::systemUser());
        $subject->requestOwnDeletion($user);
    }

    public function testRestoreOfAnErasedAccountIsRefused(): void
    {
        // Arrange
        $actor = $this->makeUser(self::ACTOR_ID, UserRole::Admin);
        $target = $this->makeUser(self::TARGET_ID, UserRole::User, UserStatus::Deleted);
        $target->method('isErased')->willReturn(true);
        $target->expects($this->never())->method('setStatus');
        $subject = $this->makeService();

        // Act
        $failure = null;
        try {
            $subject->restore($actor, $target);
        } catch (ActionException $e) {
            $failure = $e->failure;
        }

        // Assert
        self::assertSame(ActionFailure::Erased, $failure);
    }

    public function testDisplayNameHidesADeletedMember(): void
    {
        // Arrange
        $deleted = $this->makeUser(self::TARGET_ID, UserRole::User, UserStatus::Deleted);
        $deleted->method('getName')->willReturn('Alice');
        $deleted->method('isDeleted')->willReturn(true);
        $active = $this->makeUser(self::ACTOR_ID, UserRole::User, UserStatus::Active);
        $active->method('getName')->willReturn('Bob');
        $subject = $this->makeService();

        // Act
        $names = [$subject->displayName($deleted), $subject->displayName($active), $subject->displayName(null)];

        // Assert
        self::assertSame(['shared.deleted_member', 'Bob', 'shared.deleted_member'], $names);
    }

    public function testConfirmingWithoutApprovalActivatesAndWelcomes(): void
    {
        // Arrange
        $user = $this->registeredUser();
        $activity = $this->createMock(ActivityService::class);
        $activity->expects($this->once())->method('log')->with(RegistrationEmailConfirmed::TYPE, $user, []);
        $welcome = $this->createMock(WelcomeEmail::class);
        $welcome->expects($this->once())->method('send')->with(['user' => $user]);
        $subject = $this->makeService(em: $this->transactionalEntityManager(), activityService: $activity, welcomeEmail: $welcome);

        // Act
        $confirmed = $subject->confirmRegistration($user, static fn(): bool => true);

        // Assert
        static::assertTrue($confirmed);
        static::assertSame(UserStatus::Active, $user->getStatus());
    }

    public function testConfirmingWaitsForApprovalWhenAProviderAsksForIt(): void
    {
        // Arrange
        $user = $this->registeredUser();
        $provider = $this->createStub(RegistrationApprovalProviderInterface::class);
        $provider->method('requiresApproval')->willReturn(true);
        $welcome = $this->createMock(WelcomeEmail::class);
        $welcome->expects($this->never())->method('send');
        $subject = $this->makeService(em: $this->transactionalEntityManager(), welcomeEmail: $welcome, approvalProviders: [$provider]);

        // Act
        $subject->confirmRegistration($user, static fn(): bool => true);

        // Assert
        static::assertSame(UserStatus::EmailVerified, $user->getStatus());
    }

    public function testConfirmingFallsBackToTheInstallationSettingWhenNoProviderAnswers(): void
    {
        // Arrange
        $user = $this->registeredUser();
        $provider = $this->createStub(RegistrationApprovalProviderInterface::class);
        $provider->method('requiresApproval')->willReturn(null);
        $subject = $this->makeService(em: $this->transactionalEntityManager(), automaticRegistration: false, approvalProviders: [$provider]);

        // Act
        $subject->confirmRegistration($user, static fn(): bool => true);

        // Assert
        static::assertSame(UserStatus::EmailVerified, $user->getStatus());
    }

    public function testAnAlreadyClaimedCodeConfirmsNothing(): void
    {
        // Arrange
        $user = $this->registeredUser();
        $userRepo = $this->createStub(UserRepository::class);
        $userRepo->method('consumeRegcode')->willReturn(false);
        $em = $this->transactionalEntityManager();
        $em->expects($this->never())->method('flush');
        $welcome = $this->createMock(WelcomeEmail::class);
        $welcome->expects($this->never())->method('send');
        $subject = $this->makeService(em: $em, welcomeEmail: $welcome, userRepo: $userRepo);

        // Act
        $confirmed = $subject->confirmRegistrationCode($user, 'abc123');

        // Assert
        static::assertFalse($confirmed);
        static::assertSame(UserStatus::Registered, $user->getStatus());
    }

    public function testTheWelcomeMailWaitsForTheCommit(): void
    {
        // Arrange
        $user = $this->registeredUser();
        $userRepo = $this->createStub(UserRepository::class);
        $userRepo->method('consumeRegcode')->willReturn(true);
        $committed = false;
        $em = $this->createMock(EntityManagerInterface::class);
        $em
            ->expects($this->once())
            ->method('wrapInTransaction')
            ->willReturnCallback(static function (callable $func) use (&$committed): mixed {
                $result = $func();
                $committed = true;

                return $result;
            });
        $welcome = $this->createMock(WelcomeEmail::class);
        $welcome
            ->expects($this->once())
            ->method('send')
            ->willReturnCallback(function () use (&$committed): int {
                $this->assertTrue($committed);

                return 1;
            });
        $subject = $this->makeService(em: $em, welcomeEmail: $welcome, userRepo: $userRepo);

        // Act
        $confirmed = $subject->confirmRegistrationCode($user, 'abc123');

        // Assert
        static::assertTrue($confirmed);
        static::assertSame(UserStatus::Active, $user->getStatus());
    }

    private function transactionalEntityManager(): EntityManagerInterface&MockObject
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(static fn(callable $func): mixed => $func());

        return $em;
    }

    private function registeredUser(): User
    {
        $user = new User();
        $user->setStatus(UserStatus::Registered);

        return $user;
    }

    private function makeUser(int $id, UserRole $role, UserStatus $status = UserStatus::Active): User&MockObject
    {
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn($id);
        $user->method('getRole')->willReturn($role);
        $user->method('getStatus')->willReturn($status);

        return $user;
    }

    private function makeService(
        ?EntityManagerInterface $em = null,
        ?EntityActionDispatcher $dispatcher = null,
        ?ActivityService $activityService = null,
        ?WelcomeEmail $welcomeEmail = null,
        ?MemberRestrictedEmail $restrictedEmail = null,
        array $deletionBlockers = [],
        ?UserRepository $userRepo = null,
        bool $automaticRegistration = true,
        array $approvalProviders = [],
        ?TriggerInterface $tasks = null,
    ): UserService {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $configService = $this->createStub(ConfigService::class);
        $configService->method('isAutomaticRegistration')->willReturn($automaticRegistration);

        return new UserService(
            userRepo: $userRepo ?? $this->createStub(UserRepository::class),
            em: $em ?? $this->createStub(EntityManagerInterface::class),
            dispatcher: $dispatcher ?? $this->createStub(EntityActionDispatcher::class),
            activityService: $activityService ?? $this->createStub(ActivityService::class),
            welcomeEmail: $welcomeEmail ?? $this->createStub(WelcomeEmail::class),
            restrictedEmail: $restrictedEmail ?? $this->createStub(MemberRestrictedEmail::class),
            translator: $translator,
            clock: new MockClock('2026-11-22 10:00:00'),
            deletionBlockers: $deletionBlockers,
            configService: $configService,
            approvalProviders: $approvalProviders,
            tasks: $tasks ?? $this->createStub(TriggerInterface::class),
        );
    }
}
