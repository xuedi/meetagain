<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Entity\User;
use App\EntityActionInterface;
use App\Enum\EntityAction;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Plugin\Association\Repository\BulletinRepository;
use Plugin\Association\Repository\MemberRepository;

final readonly class ErasureHandler implements EntityActionInterface
{
    public function __construct(
        private MemberRepository $members,
        private BulletinRepository $bulletins,
        private RegisterService $register,
        private ClaimService $claims,
        private EntityManagerInterface $entityManager,
    ) {}

    #[Override]
    public function onEntityAction(EntityAction $action, int $entityId): void
    {
        if ($action !== EntityAction::EraseUser) {
            return;
        }

        $user = $this->entityManager->find(User::class, $entityId);
        if (!$user instanceof User) {
            return;
        }

        foreach ($this->members->findForUser($user) as $member) {
            $this->register->unlink($member, null);
        }
        $this->claims->deleteForUser($user);
        $this->bulletins->forgetAuthor($user);
    }
}
