<?php declare(strict_types=1);

namespace App\Service\Member;

use App\Activity\ActivityService;
use App\Activity\Messages\PasswordChanged;
use App\Activity\Messages\PasswordReset;
use App\Activity\Messages\PasswordResetRequest;
use App\Emails\Types\PasswordResetEmail;
use App\Entity\User;
use App\Enum\UserStatus;
use App\Repository\UserRepository;
use App\Security\PasswordChangedHandlerInterface;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Module\Email\Contract\BlocklistInterface;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

readonly class PasswordResetService
{
    public function __construct(
        private UserRepository $userRepository,
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $hasher,
        private ActivityService $activityService,
        private PasswordResetEmail $passwordResetEmail,
        private BlocklistInterface $blocklist,
        private LoggerInterface $logger,
        private UserService $userService,
        #[AutowireIterator(PasswordChangedHandlerInterface::class)]
        private iterable $passwordChangedHandlers,
    ) {}

    public function requestReset(string $email): ?User
    {
        if ($this->blocklist->isBlocked($email)) {
            $this->logger->info('Password reset refused: the address is on the email blocklist');

            return null;
        }

        $user = $this->userRepository->findOneBy(['email' => $email]);
        if ($user === null || $this->isClosed($user)) {
            return null;
        }

        $user->setRegcode($this->generateResetToken());
        $user->setRegcodeExpiresAt(new DateTimeImmutable('+24 hours'));
        $this->em->persist($user);
        $this->em->flush();

        $this->activityService->log(PasswordResetRequest::TYPE, $user);
        $this->passwordResetEmail->send(['user' => $user]);

        return $user;
    }

    public function findUserByResetCode(string $code): ?User
    {
        $user = $this->userRepository->findOneBy(['regcode' => $code]);

        if ($user === null || $user->isRegcodeExpired() || $this->isClosed($user)) {
            return null;
        }

        return $user;
    }

    public function resetPassword(User $user, #[SensitiveParameter] string $code, #[SensitiveParameter] string $newPassword): bool
    {
        if ($this->blocklist->isBlocked((string) $user->getEmail())) {
            $this->logger->info('Password reset finalize refused: the address is on the email blocklist', [
                'userId' => $user->getId(),
            ]);

            return false;
        }

        $claimAndSetPassword = function () use ($user, $code, $newPassword): bool {
            if (!$this->userRepository->consumeRegcode($user, $code)) {
                return false;
            }
            $user->setPassword($this->hasher->hashPassword($user, $newPassword));
            $this->em->persist($user);
            $this->em->flush();

            return true;
        };
        $reset = $user->getStatus() === UserStatus::Registered
            ? $this->userService->confirmRegistration($user, $claimAndSetPassword)
            : $this->em->wrapInTransaction($claimAndSetPassword);
        if (!$reset) {
            return false;
        }

        $this->activityService->log(PasswordReset::TYPE, $user);
        $this->notifyHandlers($user);

        return true;
    }

    public function changePassword(User $user, #[SensitiveParameter] string $newPassword): void
    {
        $user->setPassword($this->hasher->hashPassword($user, $newPassword));

        $this->em->persist($user);
        $this->em->flush();

        $this->activityService->log(PasswordChanged::TYPE, $user);
        $this->notifyHandlers($user);
    }

    private function notifyHandlers(User $user): void
    {
        foreach ($this->passwordChangedHandlers as $handler) {
            $handler->onPasswordChanged($user);
        }
    }

    private function isClosed(User $user): bool
    {
        return in_array($user->getStatus(), [UserStatus::Blocked, UserStatus::Deleted, UserStatus::Denied], true);
    }

    private function generateResetToken(): string
    {
        return bin2hex(random_bytes(32));
    }
}
