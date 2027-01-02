<?php declare(strict_types=1);

namespace App\Security;

use Override;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Signature\SignatureHasher;
use Symfony\Component\Security\Core\User\UserInterface;

#[AsDecorator('security.authenticator.remember_me_signature_hasher.main')]
final class HostBoundSignatureHasher extends SignatureHasher
{
    public function __construct(
        #[AutowireDecorated]
        private readonly SignatureHasher $inner,
        private readonly RequestStack $requestStack,
    ) {}

    #[Override]
    public function acceptSignatureHash(string $userIdentifier, int $expires, string $hash, array $parameters = []): void
    {
        $this->inner->acceptSignatureHash($userIdentifier, $expires, $hash, $this->withHost($parameters));
    }

    #[Override]
    public function verifySignatureHash(UserInterface $user, int $expires, string $hash, array $parameters = []): void
    {
        $this->inner->verifySignatureHash($user, $expires, $hash, $this->withHost($parameters));
    }

    #[Override]
    public function computeSignatureHash(UserInterface $user, int $expires, array $parameters = []): string
    {
        return $this->inner->computeSignatureHash($user, $expires, $this->withHost($parameters));
    }

    /**
     * @param array<string, scalar> $parameters
     * @return array<string, scalar>
     */
    private function withHost(array $parameters): array
    {
        return $parameters + ['host' => (string) $this->requestStack->getMainRequest()?->getHost()];
    }
}
