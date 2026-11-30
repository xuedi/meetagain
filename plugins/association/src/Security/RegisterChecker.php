<?php declare(strict_types=1);

namespace Plugin\Association\Security;

use App\Entity\User;
use App\Publisher\PluginSettings\Resolver;
use App\Security\Permission\CheckerInterface;
use App\Security\Permission\Context;
use App\Service\Config\PluginService;
use Override;
use Plugin\Association\Entity\OfficeAccess;
use Plugin\Association\Kernel;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Service\ResetInterface;

final class RegisterChecker implements CheckerInterface, ResetInterface
{
    public const string ATTRIBUTE = 'association.register';
    public const string READ_ATTRIBUTE = 'association.register_read';

    /**
     * @var array<string, array{0: ?OfficeAccess, 1: bool}>
     */
    private array $memo = [];

    public function __construct(
        private readonly Security $security,
        private readonly Resolver $resolver,
        private readonly PluginService $plugins,
        private readonly OrganizationService $organizations,
        private readonly OfficeService $offices,
    ) {}

    #[Override]
    public function supports(string $attribute, mixed $subject): bool
    {
        return ($attribute === self::ATTRIBUTE || $attribute === self::READ_ATTRIBUTE) && $subject === null;
    }

    #[Override]
    public function vote(string $attribute, Context $context): ?bool
    {
        if (!in_array(Kernel::KEY, $this->plugins->getActiveList(), true)) {
            return false;
        }

        if ($context->isAdmin) {
            return true;
        }

        if ($context->actor === null) {
            return false;
        }

        [$access, $hasLinkedManager] = $this->offices($context->actor);
        if ($access === OfficeAccess::Manage || $access === OfficeAccess::Read && $attribute === self::READ_ATTRIBUTE) {
            return true;
        }

        if ($hasLinkedManager || $this->resolver->resolveScopeId() === null) {
            return false;
        }

        return $this->security->isGranted('ROLE_ORGANIZER');
    }

    #[Override]
    public function reset(): void
    {
        $this->memo = [];
    }

    /**
     * @return array{0: ?OfficeAccess, 1: bool}
     */
    private function offices(User $actor): array
    {
        $key = sprintf('%s:%d', $this->resolver->resolveScopeId() ?? '', (int) $actor->getId());
        if (!isset($this->memo[$key])) {
            $organization = $this->organizations->current();
            $this->memo[$key] = $organization === null
                ? [null, false]
                : [$this->offices->accessOf($organization, $actor), $this->offices->hasLinkedManager($organization)];
        }

        return $this->memo[$key];
    }
}
