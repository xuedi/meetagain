<?php declare(strict_types=1);

namespace Plugin\Association;

use App\Entity\Link;
use App\Entity\User;
use App\Enum\EventTileLocation;
use App\Enum\WarmCacheType;
use App\Plugin;
use App\Publisher\PluginSettings\Resolver;
use App\ValueObject\LinkCollection;
use Override;
use Plugin\Association\Assembly\Tile;
use Plugin\Association\Repository\OrganizationRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Service\ResetInterface;

class Kernel implements Plugin, ResetInterface
{
    public const string KEY = 'association';
    public const int NAV_PRIORITY = 175;

    /**
     * @var array<string, bool>
     */
    private array $hasOrganization = [];

    public function __construct(
        private readonly OrganizationRepository $organizations,
        private readonly Resolver $resolver,
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly Tile $tile,
    ) {}

    #[Override]
    public function getPluginKey(): string
    {
        return self::KEY;
    }

    #[Override]
    public function getLinkCollection(): LinkCollection
    {
        if (!$this->security->getUser() instanceof User || !$this->hasOrganization()) {
            return LinkCollection::empty();
        }

        return LinkCollection::empty()->withNavLinks([
            new Link(slug: $this->urlGenerator->generate('app_association'), name: 'association_membership.menu', priority: self::NAV_PRIORITY),
        ]);
    }

    #[Override]
    public function reset(): void
    {
        $this->hasOrganization = [];
    }

    #[Override]
    public function getEventTile(int $eventId, EventTileLocation $location): ?string
    {
        return $location === EventTileLocation::Center ? $this->tile->render($eventId) : null;
    }

    #[Override]
    public function getFooterAbout(): ?string
    {
        return null;
    }

    #[Override]
    public function getEventListItemTags(int $eventId): array
    {
        return [];
    }

    #[Override]
    public function warmCache(WarmCacheType $type, array $ids): void {}

    #[Override]
    public function getStylesheets(): array
    {
        return ['styles/association.css'];
    }

    #[Override]
    public function getJavascripts(): array
    {
        return [];
    }

    private function hasOrganization(): bool
    {
        $scopeId = $this->resolver->resolveScopeId();

        return $this->hasOrganization[$scopeId ?? ''] ??= $this->organizations->findForScope($scopeId) !== null;
    }
}
