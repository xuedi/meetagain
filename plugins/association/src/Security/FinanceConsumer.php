<?php declare(strict_types=1);

namespace Plugin\Association\Security;

use App\Service\Security\SecretBox;
use App\Service\Security\SecretBoxConsumerInterface;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Plugin\Association\Repository\BankEntryRepository;
use Plugin\Association\Repository\MandateRepository;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Repository\VoucherRepository;
use Plugin\Association\Service\VoucherService;

final readonly class FinanceConsumer implements SecretBoxConsumerInterface
{
    public function __construct(
        private MemberRepository $members,
        private MandateRepository $mandates,
        private BankEntryRepository $entries,
        private VoucherRepository $vouchers,
        private VoucherService $files,
        private EntityManagerInterface $em,
    ) {}

    #[Override]
    public function getKey(): string
    {
        return 'association_admin_finances.secretbox_label';
    }

    #[Override]
    public function count(): int
    {
        return (
            $this->members->countWithBirthDate() + $this->mandates->countWithIban() + $this->entries->countWithCounterpartyIban() + $this->vouchers->count([])
        );
    }

    #[Override]
    public function reencrypt(SecretBox $from, SecretBox $to, bool $write): array
    {
        $tally = ['reencrypted' => 0, 'current' => 0];
        foreach ($this->members->findWithBirthDate() as $member) {
            $this->move($from, $to, (string) $member->getEncryptedBirthDate(), $member->setEncryptedBirthDate(...), $write, $tally);
        }
        foreach ($this->mandates->findWithIban() as $mandate) {
            $this->move($from, $to, (string) $mandate->getEncryptedIban(), $mandate->setEncryptedIban(...), $write, $tally);
        }
        foreach ($this->entries->findWithCounterpartyIban() as $entry) {
            $this->move($from, $to, (string) $entry->getEncryptedCounterpartyIban(), $entry->setEncryptedCounterpartyIban(...), $write, $tally);
        }

        foreach ($this->vouchers->findAll() as $voucher) {
            $sealed = $this->files->sealed($voucher);
            if ($sealed === null) {
                continue;
            }
            $this->move(
                $from,
                $to,
                $sealed,
                function (?string $moved) use ($voucher): void {
                    $this->files->writeSealed($voucher, (string) $moved);
                },
                $write,
                $tally,
            );
        }

        if ($write && $tally['reencrypted'] > 0) {
            $this->em->flush();
        }

        return $tally;
    }

    /**
     * @param callable(?string): void $store
     * @param array{reencrypted: int, current: int} $tally
     */
    private function move(SecretBox $from, SecretBox $to, string $encrypted, callable $store, bool $write, array &$tally): void
    {
        $moved = $to->reencrypt($from, $encrypted);
        if ($moved === null) {
            ++$tally['current'];

            return;
        }

        ++$tally['reencrypted'];
        if ($write) {
            $store($moved);
        }
    }
}
