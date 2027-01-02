<?php declare(strict_types=1);

namespace App\Service\Security;

use App\Repository\IncidentRepository;
use App\Service\Security\Provider\AbstractSecurityProvider;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

readonly class Unblocker
{
    /**
     * @param iterable<SecurityProviderInterface> $providers
     */
    public function __construct(
        #[AutowireIterator(SecurityProviderInterface::class)]
        private iterable $providers,
        private BlockedSessionStore $blockStore,
        private RequestIdentityResolver $identityResolver,
        private IncidentRepository $incidentRepository,
        private ClockInterface $clock,
    ) {}

    public function unblock(string $sessionId, string $ip): void
    {
        foreach ($this->providers as $provider) {
            $provider->forget($sessionId, $ip);
        }

        if ($sessionId !== '') {
            $this->blockStore->unblockSession($sessionId);
        }
        if ($ip !== '') {
            $this->blockStore->unblockIp($ip);
        }
    }

    public function unblockAddress(string $ip): int
    {
        $since = $this->clock->now()->modify(sprintf('-%d seconds', AbstractSecurityProvider::STATE_TTL_SECONDS));
        $sessionIds = [
            $this->identityResolver->addressKey($ip),
            ...$this->incidentRepository->findSessionIdsByIp($ip, $since),
        ];

        $lifted = $this->blockStore->isIpBlocked($ip) ? 1 : 0;
        foreach (array_unique($sessionIds) as $sessionId) {
            if ($this->blockStore->isSessionBlocked($sessionId)) {
                ++$lifted;
            }
            $this->unblock($sessionId, $ip);
        }

        return $lifted;
    }
}
