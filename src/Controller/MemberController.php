<?php declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\ImageType;
use App\Enum\UserRole;
use App\Filter\Member\MemberFilterService;
use App\Filter\Member\ModerationFilterInterface;
use App\Service\Media\ImageLocationService;
use App\Service\Media\ImageService;
use App\Service\Member\ActionException;
use App\Service\Member\ActionFailure;
use App\Service\Member\BlockingService;
use App\Service\Member\DirectoryCaptionProviderInterface;
use App\Service\Member\FriendshipService;
use App\Service\Member\RestrictionScopeInterface;
use App\Service\Member\UserService;
use Doctrine\ORM\EntityManagerInterface;
use Module\Geo\Contract\CityView;
use Module\Geo\Contract\DirectoryInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AuthenticationCredentialsNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/members')]
final class MemberController extends AbstractController
{
    public const string ROUTE_MEMBER = 'app_member';
    private const int PAGE_SIZE = 24;
    private const array MODERATION_RANKS = ['ROLE_ADMIN', 'ROLE_STEWARD', 'ROLE_ORGANIZER'];

    /**
     * @param iterable<ModerationFilterInterface> $moderationFilters
     * @param iterable<DirectoryCaptionProviderInterface> $captionProviders
     * @param iterable<RestrictionScopeInterface> $restrictionScopes
     */
    public function __construct(
        private readonly UserService $userService,
        private readonly FriendshipService $service,
        private readonly ImageService $imageService,
        private readonly BlockingService $blockingService,
        private readonly MemberFilterService $memberFilterService,
        private readonly ImageLocationService $imageLocationService,
        private readonly Security $security,
        private readonly DirectoryInterface $directory,
        #[AutowireIterator(ModerationFilterInterface::class)]
        private readonly iterable $moderationFilters,
        #[AutowireIterator(DirectoryCaptionProviderInterface::class)]
        private readonly iterable $captionProviders,
        #[AutowireIterator(RestrictionScopeInterface::class)]
        private readonly iterable $restrictionScopes,
    ) {}

    #[Route('/{page}', name: self::ROUTE_MEMBER)]
    public function index(int $page = 1): Response
    {
        if (!$this->memberFilterService->isDirectoryAvailable()) {
            throw $this->createNotFoundException();
        }

        $response = $this->getResponse();
        $offset = ($page - 1) * self::PAGE_SIZE;
        $currentUser = $this->getUser();

        $filterResult = $this->memberFilterService->getUserIdFilter();
        $restrictToUserIds = $filterResult->getUserIds();

        $excludeIds = $currentUser instanceof User ? $this->blockingService->getExcludedUserIds($currentUser) : [];
        $publicOnly = !$currentUser instanceof User;
        $userTotal = $this->userService->countDirectoryMembers($publicOnly, $excludeIds, $restrictToUserIds);
        $users = $this->userService->findDirectoryMembers($publicOnly, self::PAGE_SIZE, $offset, $excludeIds, $restrictToUserIds);

        return $this->render(
            'member/index.html.twig',
            [
                'users' => $users,
                'userTotal' => $userTotal,
                'pageSize' => self::PAGE_SIZE,
                'pageCurrent' => $page,
                'pageTotal' => ceil($userTotal / self::PAGE_SIZE),
                'caption' => $this->directoryCaption(),
            ],
            $response,
        );
    }

    #[Route('/view/{id}', name: 'app_member_view')]
    public function view(Request $request, int $id): Response
    {
        if (!$this->getUser() instanceof UserInterface) {
            return $this->redirectToRoute('app_login');
        }

        $response = $this->getResponse();
        try {
            $currentUser = $this->getAuthedUser();
            $userDetails = $this->userService->findUser($id);

            if ($userDetails === null || $userDetails->isDeleted() || !$this->memberFilterService->isMemberAccessible($id)) {
                throw $this->createNotFoundException();
            }

            if ($this->blockingService->hasBlocked($userDetails, $currentUser)) {
                throw $this->createAccessDeniedException();
            }

            $hasBlockedTarget = $this->blockingService->hasBlocked($currentUser, $userDetails);
            $scope = $this->restrictionScope($userDetails);

            return $this->render(
                'member/view.html.twig',
                [
                    'currentUser' => $currentUser,
                    'userDetails' => $userDetails,
                    'isFollow' => $currentUser->getFollowing()->contains($userDetails),
                    'isBlocked' => $hasBlockedTarget,
                    'canModerate' => $this->mayModerate($currentUser, $userDetails),
                    'canRestrict' => $scope !== null || $this->isGranted('ROLE_ADMIN'),
                    'restrictionPlace' => $scope?->getName(),
                    'isRestricted' => $scope === null ? $userDetails->isRestricted() === true : $scope->isRestricted($userDetails),
                    'city' => $this->publicCity($userDetails, $request->getLocale()),
                ],
                $response,
            );
        } catch (AuthenticationCredentialsNotFoundException) {
            throw $this->createAccessDeniedException();
        }
    }

    #[Route('/toggleFollow/{id}', name: 'app_member_toggle_follow', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function toggleFollow(Request $request, int $id): Response
    {
        if (!$this->isCsrfTokenValid('app_member_toggle_follow' . $id, (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }

        return $this->service->toggleFollow($id, 'app_member_view');
    }

    #[Route('/rotate-avatar/{id}', name: 'app_member_rotate_avatar', methods: ['POST'])]
    #[IsGranted('ROLE_ORGANIZER')]
    public function rotateProfileImage(Request $request, int $id): Response
    {
        $user = $this->findModeratableMember($request, 'app_member_rotate_avatar', $id);

        if ($user->getImage() !== null) {
            $this->imageService->rotate($user->getImage());
        }

        return $this->redirectToRoute('app_member_view', ['id' => $id]);
    }

    #[Route('/remove-image/{id}', name: 'app_member_remove_avatar', methods: ['POST'])]
    #[IsGranted('ROLE_ORGANIZER')]
    public function removeProfileImage(Request $request, EntityManagerInterface $em, int $id): Response
    {
        $user = $this->findModeratableMember($request, 'app_member_remove_avatar', $id);

        $oldImageId = $user->getImage()?->getId();
        $user->setImage(null);
        $em->persist($user);
        $em->flush();

        if ($oldImageId !== null) {
            $this->imageLocationService->removeLocation($oldImageId, ImageType::ProfilePicture, $user->getId());
        }

        return $this->redirectToRoute('app_member_view', ['id' => $id]);
    }

    #[Route('/restrict/{id}', name: 'app_member_restrict', methods: ['POST'])]
    #[IsGranted('ROLE_ORGANIZER')]
    public function restrictUser(Request $request, int $id): Response
    {
        $user = $this->findModeratableMember($request, 'app_member_restrict', $id);
        $scope = $this->restrictionScope($user);
        if ($scope === null) {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
        }

        $reason = $request->request->getString('reason');
        try {
            $scope === null ? $this->userService->restrict($this->getAuthedUser(), $user, $reason) : $scope->restrict($this->getAuthedUser(), $user, $reason);
        } catch (ActionException $e) {
            $this->flashRestrictionFailure($e);
        }

        return $this->redirectToRoute('app_member_view', ['id' => $id]);
    }

    #[Route('/verify/{id}', name: 'app_member_verify', methods: ['POST'])]
    #[IsGranted('ROLE_ORGANIZER')]
    public function verifyUser(Request $request, int $id): Response
    {
        $user = $this->findModeratableMember($request, 'app_member_verify', $id);

        $this->userService->toggleVerified($this->getAuthedUser(), $user);

        return $this->redirectToRoute('app_member_view', ['id' => $id]);
    }

    private function findModeratableMember(Request $request, string $tokenId, int $id): User
    {
        if (!$this->isCsrfTokenValid($tokenId . $id, (string) $request->request->get('_token'))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }

        $user = $this->userService->findUser($id);
        if ($user === null || !$this->memberFilterService->isMemberAccessible($id)) {
            throw $this->createNotFoundException('Member not found in current context.');
        }
        if (!$this->mayModerate($this->getAuthedUser(), $user)) {
            throw $this->createAccessDeniedException('Members of equal or higher rank cannot be moderated.');
        }

        return $user;
    }

    private function restrictionScope(User $target): ?RestrictionScopeInterface
    {
        foreach ($this->restrictionScopes as $scope) {
            if ($scope->covers($target)) {
                return $scope;
            }
        }

        return null;
    }

    private function flashRestrictionFailure(ActionException $e): void
    {
        $message = match ($e->failure) {
            ActionFailure::AdminTarget => 'restriction.flash_admin_target',
            ActionFailure::MissingReason => 'restriction.flash_missing_reason',
            default => null,
        };
        if ($message !== null) {
            $this->addFlash('error', $message);
        }
    }

    private function directoryCaption(): ?string
    {
        foreach ($this->captionProviders as $provider) {
            $caption = $provider->getDirectoryCaptionHtml();
            if ($caption !== null) {
                return $caption;
            }
        }

        return null;
    }

    private function publicCity(User $member, string $locale): ?CityView
    {
        $cityId = $member->getCityId();

        return $cityId === null || !$member->isPublic() ? null : $this->directory->findCity($cityId, $locale);
    }

    private function mayModerate(User $actor, User $target): bool
    {
        if ($actor->getId() === $target->getId() || $target->getRole() === UserRole::System) {
            return false;
        }

        $actorRank = $this->moderationRank(fn(string $role): bool => $this->security->isGranted($role));
        $targetRank = $this->moderationRank(fn(string $role): bool => $this->security->isGrantedForUser($target, $role));
        if ($actorRank <= $targetRank) {
            return false;
        }

        foreach ($this->moderationFilters as $filter) {
            if ($filter->mayModerate($actor, $target) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param callable(string): bool $isGranted
     */
    private function moderationRank(callable $isGranted): int
    {
        foreach (self::MODERATION_RANKS as $index => $role) {
            if ($isGranted($role)) {
                return count(self::MODERATION_RANKS) - $index;
            }
        }

        return 0;
    }
}
