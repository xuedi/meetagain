<?php declare(strict_types=1);

namespace Plugin\Association\Security;

use App\Service\Security\SecretBox;
use DateTimeImmutable;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\Mandate;
use Plugin\Association\Entity\Member;

readonly class FinanceCipher
{
    private const string DATE = '!Y-m-d';

    public function __construct(
        private SecretBox $box,
    ) {}

    public function encrypt(?string $cleartext): ?string
    {
        return $cleartext === null || $cleartext === '' ? null : $this->box->encrypt($cleartext);
    }

    public function decrypt(?string $encrypted): ?string
    {
        return $encrypted === null || $encrypted === '' ? null : $this->box->decrypt($encrypted);
    }

    public function birthDateOf(Member $member): ?DateTimeImmutable
    {
        $cleartext = $this->decrypt($member->getEncryptedBirthDate());
        $date = $cleartext === null ? false : DateTimeImmutable::createFromFormat(self::DATE, $cleartext);

        return $date === false ? null : $date;
    }

    public function setBirthDate(Member $member, ?DateTimeImmutable $birthDate): void
    {
        $current = $this->birthDateOf($member)?->format('Y-m-d');
        if ($current === $birthDate?->format('Y-m-d')) {
            return;
        }
        $member->setEncryptedBirthDate($this->encrypt($birthDate?->format('Y-m-d')));
    }

    public function ibanOf(Mandate $mandate): ?string
    {
        return $this->decrypt($mandate->getEncryptedIban());
    }

    public function setIban(Mandate $mandate, ?string $iban): void
    {
        $mandate->setEncryptedIban($this->encrypt($iban));
    }

    public function counterpartyIbanOf(BankEntry $entry): ?string
    {
        return $this->decrypt($entry->getEncryptedCounterpartyIban());
    }

    public function setCounterpartyIban(BankEntry $entry, ?string $iban): void
    {
        $entry->setEncryptedCounterpartyIban($this->encrypt($iban));
    }
}
