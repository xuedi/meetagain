<?php declare(strict_types=1);

namespace Plugin\Fediverse\Security;

use App\Service\Security\SecretBox;
use App\Service\Security\SecretBoxConsumerInterface;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Plugin\Fediverse\Repository\AccountRepository;

final readonly class PrivateKeyConsumer implements SecretBoxConsumerInterface
{
    public function __construct(
        private AccountRepository $accountRepository,
        private EntityManagerInterface $em,
    ) {}

    #[Override]
    public function getKey(): string
    {
        return 'fediverse_config.secretbox_label';
    }

    #[Override]
    public function count(): int
    {
        return $this->accountRepository->count([]);
    }

    #[Override]
    public function reencrypt(SecretBox $from, SecretBox $to, bool $write): array
    {
        $tally = ['reencrypted' => 0, 'current' => 0];
        foreach ($this->accountRepository->findAll() as $account) {
            $moved = $to->reencrypt($from, $account->getEncryptedPrivateKey());
            if ($moved === null) {
                ++$tally['current'];
                continue;
            }

            ++$tally['reencrypted'];
            if ($write) {
                $account->setEncryptedPrivateKey($moved);
            }
        }

        if ($write && $tally['reencrypted'] > 0) {
            $this->em->flush();
        }

        return $tally;
    }
}
