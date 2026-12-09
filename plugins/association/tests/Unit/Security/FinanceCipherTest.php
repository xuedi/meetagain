<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Security;

use App\Service\Security\SecretBox;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\Mandate;
use Plugin\Association\Entity\MandateChannel;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\BankEntryRepository;
use Plugin\Association\Repository\MandateRepository;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Repository\VoucherRepository;
use Plugin\Association\Security\FinanceCipher;
use Plugin\Association\Security\FinanceConsumer;
use Plugin\Association\Service\VoucherService;

class FinanceCipherTest extends TestCase
{
    public function testBirthDatesAndIbansAreStoredEncryptedAndReadBack(): void
    {
        // Arrange
        $cipher = new FinanceCipher($this->box());
        [$member, $mandate, $entry] = $this->records();

        // Act
        $cipher->setBirthDate($member, new DateTimeImmutable('1987-01-15'));
        $cipher->setIban($mandate, 'DE89370400440532013000');
        $cipher->setCounterpartyIban($entry, 'DE02200505501015871393');

        // Assert
        static::assertStringNotContainsString('1987', (string) $member->getEncryptedBirthDate());
        static::assertStringNotContainsString('DE89', (string) $mandate->getEncryptedIban());
        static::assertSame('1987-01-15', $cipher->birthDateOf($member)?->format('Y-m-d'));
        static::assertSame('DE89370400440532013000', $cipher->ibanOf($mandate));
        static::assertSame('DE02200505501015871393', $cipher->counterpartyIbanOf($entry));
    }

    public function testAnEmptyValueStaysEmpty(): void
    {
        // Arrange
        $cipher = new FinanceCipher($this->box());
        [$member] = $this->records();

        // Act
        $cipher->setBirthDate($member, null);

        // Assert
        static::assertNull($member->getEncryptedBirthDate());
        static::assertNull($cipher->encrypt(''));
        static::assertNull($cipher->decrypt(null));
    }

    public function testTheConsumerMovesEveryEncryptedValueToTheNewKey(): void
    {
        // Arrange
        $old = $this->box();
        $new = $this->box();
        $cipher = new FinanceCipher($old);
        [$member, $mandate, $entry] = $this->records();
        $cipher->setBirthDate($member, new DateTimeImmutable('1987-01-15'));
        $cipher->setIban($mandate, 'DE89370400440532013000');
        $cipher->setCounterpartyIban($entry, 'DE02200505501015871393');
        $members = $this->createStub(MemberRepository::class);
        $members->method('findWithBirthDate')->willReturn([$member]);
        $mandates = $this->createStub(MandateRepository::class);
        $mandates->method('findWithIban')->willReturn([$mandate]);
        $entries = $this->createStub(BankEntryRepository::class);
        $entries->method('findWithCounterpartyIban')->willReturn([$entry]);
        $consumer = new FinanceConsumer(
            $members,
            $mandates,
            $entries,
            $this->createStub(VoucherRepository::class),
            $this->createStub(VoucherService::class),
            $this->createStub(EntityManagerInterface::class),
        );

        // Act
        $dryRun = $consumer->reencrypt($old, $new, false);
        $tally = $consumer->reencrypt($old, $new, true);
        $again = $consumer->reencrypt($old, $new, true);

        // Assert
        static::assertSame(['reencrypted' => 3, 'current' => 0], $dryRun);
        static::assertSame(['reencrypted' => 3, 'current' => 0], $tally);
        static::assertSame(['reencrypted' => 0, 'current' => 3], $again);
        static::assertSame(
            '1987-01-15',
            new FinanceCipher($new)
                ->birthDateOf($member)
                ?->format('Y-m-d'),
        );
        static::assertSame('DE89370400440532013000', new FinanceCipher($new)->ibanOf($mandate));
    }

    /**
     * @return array{Member, Mandate, BankEntry}
     */
    private function records(): array
    {
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $member = new Member($organization, 12, new DateTimeImmutable('2020-01-01'));
        $mandate = new Mandate($member, 'JCM-12-M1', new DateTimeImmutable('2020-01-01'), MandateChannel::Paper, new DateTimeImmutable('2020-01-01'));
        $entry = new BankEntry($organization, null, 'f', new DateTimeImmutable('2026-03-05'), 18000, 'EUR', new DateTimeImmutable('2026-03-05'));

        return [$member, $mandate, $entry];
    }

    private function box(): SecretBox
    {
        return new SecretBox(base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)));
    }
}
