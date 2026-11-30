<?php declare(strict_types=1);

namespace Plugin\Association\Security;

use App\Publisher\PluginSettings\Resolver;
use App\Security\Permission\CheckerInterface;
use App\Security\Permission\Context;
use App\Service\Config\PluginService;
use Override;
use Plugin\Association\Kernel;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class RegisterChecker implements CheckerInterface
{
    public const string ATTRIBUTE = 'association.register';

    public function __construct(
        private Security $security,
        private Resolver $resolver,
        private PluginService $plugins,
    ) {}

    #[Override]
    public function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::ATTRIBUTE && $subject === null;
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

        if ($context->actor === null || $this->resolver->resolveScopeId() === null) {
            return false;
        }

        return $this->security->isGranted('ROLE_ORGANIZER');
    }
}
