<?php declare(strict_types=1);

namespace App\Service\Member;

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
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Module\Task\Contract\TriggerInterface;
use Psr\Clock\ClockInterface;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class UserService
{
    public const array ALLOWED_ROLES = ['user', 'admin'];
    public const array ALLOWED_FLAGS = ['verified'];
    private const int MAX_REASON_LENGTH = 2000;
    private const array ALLOWED_STATUS_TRANSITIONS = [
        UserStatus::EmailVerified->value => [UserStatus::Active, UserStatus::Denied],
        UserStatus::Active->value => [UserStatus::Blocked],
        UserStatus::Blocked->value => [UserStatus::Active],
        UserStatus::Registered->value => [UserStatus::Denied],
    ];

    /**
     * @param iterable<DeletionBlockerInterface> $deletionBlockers
     * @param iterable<RegistrationApprovalProviderInterface> $approvalProviders
     */
    public function __construct(
        private UserRepository $userRepo,
        private EntityManagerInterface $em,
        private EntityActionDispatcher $dispatcher,
        private ActivityService $activityService,
        private WelcomeEmail $welcomeEmail,
        private MemberRestrictedEmail $restrictedEmail,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
        #[AutowireIterator(DeletionBlockerInterface::class)]
        private iterable $deletionBlockers,
        private ConfigService $configService,
        #[AutowireIterator(RegistrationApprovalProviderInterface::class)]
        private iterable $approvalProviders,
        private TriggerInterface $tasks,
    ) {}

    public function confirmRegistrationCode(User $user, #[SensitiveParameter] string $code): bool
    {
        return $this->confirmRegistration($user, fn(): bool => $this->userRepo->consumeRegcode($user, $code));
    }

    /**
     * @param callable(): bool $claim
     */
    public function confirmRegistration(User $user, callable $claim): bool
    {
        $confirmed = $this->em->wrapInTransaction(function () use ($user, $claim): bool {
            if (!$claim()) {
                return false;
            }
            $user->setStatus($this->requiresApproval($user) ? UserStatus::EmailVerified : UserStatus::Active);
            $this->em->flush();
            $this->activityService->log(RegistrationEmailConfirmed::TYPE, $user, []);

            return true;
        });
        if ($confirmed && $user->getStatus() === UserStatus::Active) {
            $this->welcomeEmail->send(['user' => $user]);
        }

        return $confirmed;
    }

    public function findByEmail(string $email): ?User
    {
        return $this->userRepo->findOneByEmailIgnoreCase($email);
    }

    public function findUser(int $id): ?User
    {
        return $this->userRepo->find($id);
    }

    /**
     * @return list<User>
     */
    public function findUnconfirmedRegistrations(): array
    {
        return $this->userRepo->findUnconfirmedRegistrations();
    }

    /**
     * @param array<int> $ids
     * @return array<User>
     */
    public function findByIds(array $ids): array
    {
        return $this->userRepo->findBy(['id' => $ids]);
    }

    /**
     * @param array<int>|null $restrictToUserIds
     */
    public function findAllForAdmin(?array $restrictToUserIds = null): array
    {
        return $this->userRepo->findAllForAdmin($restrictToUserIds);
    }

    /**
     * @param int[] $excludeIds
     * @param array<int>|null $restrictToUserIds
     */
    public function countDirectoryMembers(bool $publicOnly, array $excludeIds, ?array $restrictToUserIds): int
    {
        return $publicOnly
            ? $this->userRepo->getNumberOfActivePublicMembers($restrictToUserIds)
            : $this->userRepo->getNumberOfActiveMembers($excludeIds, $restrictToUserIds);
    }

    /**
     * @param int[] $excludeIds
     * @param array<int>|null $restrictToUserIds
     */
    public function findDirectoryMembers(bool $publicOnly, int $limit, int $offset, array $excludeIds, ?array $restrictToUserIds): array
    {
        return $publicOnly
            ? $this->userRepo->findActivePublicMembers($limit, $offset, $restrictToUserIds)
            : $this->userRepo->findActiveMembers($limit, $offset, $excludeIds, $restrictToUserIds);
    }

    public function resolveUserName(int $id): string
    {
        return $this->userRepo->resolveUserName($id) ?? $this->translator->trans('shared.deleted_member');
    }

    public function displayName(?User $user): string
    {
        $name = $user?->getName();
        if ($name === null || $name === '' || $user?->isDeleted() === true) {
            return $this->translator->trans('shared.deleted_member');
        }

        return $name;
    }

    public function changeRole(User $actor, User $target, UserRole $newRole): void
    {
        $this->assertStructural($actor, $target);

        if ($target->getRole() === $newRole) {
            throw ActionException::noOp();
        }

        $target->setRole($newRole);
        $this->em->flush();

        $type = $newRole === UserRole::Admin ? AdminMemberPromoted::TYPE : AdminMemberDemoted::TYPE;
        $this->activityService->log($type, $actor, ['user_id' => $target->getId()]);
    }

    public function toggleVerified(User $actor, User $target): bool
    {
        $this->assertStructural($actor, $target);

        $newValue = !$target->isVerified();
        $target->setVerified($newValue);
        $this->em->flush();

        $type = $newValue ? AdminMemberVerified::TYPE : AdminMemberUnverified::TYPE;
        $this->activityService->log($type, $actor, ['user_id' => $target->getId()]);

        return $newValue;
    }

    public function restrict(User $actor, User $target, string $reason): void
    {
        $this->assertStructural($actor, $target);
        if ($target->getRole() === UserRole::Admin) {
            throw ActionException::adminTarget();
        }
        if ($target->isRestricted() === true) {
            throw ActionException::noOp();
        }
        $cleanReason = $this->requiredReason($reason);

        $target->setRestricted(true);
        $target->setRestrictedAt($this->clock->now());
        $target->setRestrictionReason($cleanReason);
        $this->em->flush();

        $this->activityService->log(AdminMemberRestricted::TYPE, $actor, ['user_id' => $target->getId()]);
        $this->restrictedEmail->send(['user' => $target, 'reason' => $cleanReason]);
    }

    public function liftRestriction(User $actor, User $target): void
    {
        $this->assertStructural($actor, $target);
        if ($target->isRestricted() !== true) {
            throw ActionException::noOp();
        }

        $target->setRestricted(false);
        $target->setRestrictedAt(null);
        $target->setRestrictionReason(null);
        $this->em->flush();

        $this->activityService->log(AdminMemberUnrestricted::TYPE, $actor, ['user_id' => $target->getId()]);
    }

    /**
     * @throws ActionException when nothing is left of the text
     */
    public function requiredReason(string $reason): string
    {
        $cleaned = trim(mb_substr(trim($reason), 0, self::MAX_REASON_LENGTH));

        return $cleaned === '' ? throw ActionException::missingReason() : $cleaned;
    }

    public function transitionStatus(User $actor, User $target, UserStatus $newStatus, ?DateTimeImmutable $blockedUntil = null): void
    {
        $this->assertStructural($actor, $target);

        $oldStatus = $target->getStatus();
        if ($oldStatus === $newStatus) {
            throw ActionException::noOp();
        }

        $allowed = self::ALLOWED_STATUS_TRANSITIONS[$oldStatus->value] ?? [];
        if (!in_array($newStatus, $allowed, true)) {
            throw ActionException::invalidStatusTransition();
        }

        $target->setStatus($newStatus);
        $target->setBlockedUntil($newStatus === UserStatus::Blocked ? $blockedUntil : null);
        if ($newStatus === UserStatus::Blocked || $newStatus === UserStatus::Denied) {
            $target->setRegcode(null);
            $target->setRegcodeExpiresAt(null);
        }
        $this->em->flush();
        if ($target->getBlockedUntil() instanceof DateTimeImmutable) {
            $this->tasks->wakeAt(SuspensionExpiry::IDENTIFIER, $target->getBlockedUntil());
        }

        if ($oldStatus === UserStatus::EmailVerified && $newStatus === UserStatus::Active) {
            $this->dispatcher->dispatch(EntityAction::ApproveUser, (int) $target->getId());
            $this->welcomeEmail->send(['user' => $target]);
        }

        if ($newStatus === UserStatus::Denied) {
            $this->dispatcher->dispatch(EntityAction::DenyUser, (int) $target->getId());
        }

        $type = match (true) {
            $oldStatus === UserStatus::EmailVerified && $newStatus === UserStatus::Active => AdminMemberApproved::TYPE,
            $newStatus === UserStatus::Denied => AdminMemberDenied::TYPE,
            default => AdminMemberStatusChanged::TYPE,
        };

        $meta = ['user_id' => $target->getId()];
        if ($type === AdminMemberStatusChanged::TYPE) {
            $meta['old'] = $oldStatus->value;
            $meta['new'] = $newStatus->value;
        }
        if ($target->getBlockedUntil() instanceof DateTimeImmutable) {
            $meta['until'] = $target->getBlockedUntil()->format('Y-m-d H:i');
        }
        $this->activityService->log($type, $actor, $meta);
    }

    public function requestDeletion(User $actor, User $target): void
    {
        $this->assertStructural($actor, $target);

        $oldStatus = $target->getStatus();
        $this->markDeleted($target);

        $this->activityService->log(AdminMemberStatusChanged::TYPE, $actor, [
            'user_id' => $target->getId(),
            'old' => $oldStatus->value,
            'new' => UserStatus::Deleted->value,
        ]);
    }

    public function requestOwnDeletion(User $user): void
    {
        if ($user->getRole() === UserRole::System) {
            throw ActionException::systemUser();
        }

        $this->markDeleted($user);
    }

    public function findDeletionBlocker(User $user): ?DeletionBlock
    {
        foreach ($this->deletionBlockers as $blocker) {
            $block = $blocker->blockReason($user);
            if ($block instanceof DeletionBlock) {
                return $block;
            }
        }

        return null;
    }

    public function restore(User $actor, User $target): void
    {
        $this->assertStructural($actor, $target);

        $oldStatus = $target->getStatus();
        if ($oldStatus === UserStatus::Active) {
            throw ActionException::noOp();
        }
        if ($target->isErased()) {
            throw ActionException::erased();
        }

        $target->setStatus(UserStatus::Active);
        $target->setDeletionRequestedAt(null);
        $this->em->persist($target);
        $this->em->flush();

        $this->activityService->log(AdminMemberStatusChanged::TYPE, $actor, [
            'user_id' => $target->getId(),
            'old' => $oldStatus->value,
            'new' => UserStatus::Active->value,
        ]);
    }

    private function requiresApproval(User $user): bool
    {
        foreach ($this->approvalProviders as $provider) {
            $answer = $provider->requiresApproval($user);
            if ($answer !== null) {
                return $answer;
            }
        }

        return !$this->configService->isAutomaticRegistration();
    }

    private function markDeleted(User $target): void
    {
        if ($target->getStatus() === UserStatus::Deleted) {
            throw ActionException::noOp();
        }

        $block = $this->findDeletionBlocker($target);
        if ($block instanceof DeletionBlock) {
            throw ActionException::deletionBlocked($block);
        }

        $target->setStatus(UserStatus::Deleted);
        $target->setDeletionRequestedAt($this->clock->now());
        $target->setRegcode(null);
        $target->setRegcodeExpiresAt(null);
        $this->em->persist($target);
        $this->em->flush();

        $this->dispatcher->dispatch(EntityAction::DeleteUser, (int) $target->getId());
    }

    private function assertStructural(User $actor, User $target): void
    {
        if ($actor->getId() === $target->getId()) {
            throw ActionException::selfModification();
        }

        if ($target->getRole() === UserRole::System) {
            throw ActionException::systemUser();
        }
    }
}
