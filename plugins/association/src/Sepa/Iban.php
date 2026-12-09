<?php declare(strict_types=1);

namespace Plugin\Association\Sepa;

final readonly class Iban
{
    private const int VISIBLE_HEAD = 4;
    private const int VISIBLE_TAIL = 4;

    public function normalise(string $iban): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $iban));
    }

    public function country(string $iban): string
    {
        return substr($this->normalise($iban), 0, 2);
    }

    public function format(string $iban): string
    {
        return implode(' ', str_split($this->normalise($iban), 4));
    }

    public function mask(string $iban): string
    {
        $iban = $this->normalise($iban);
        $length = strlen($iban);
        if ($length <= (self::VISIBLE_HEAD + self::VISIBLE_TAIL)) {
            return $this->format($iban);
        }
        $hidden = str_repeat('*', $length - self::VISIBLE_HEAD - self::VISIBLE_TAIL);
        $masked = substr($iban, 0, self::VISIBLE_HEAD) . $hidden . substr($iban, -self::VISIBLE_TAIL);

        return implode(' ', str_split($masked, 4));
    }

    public function same(?string $a, ?string $b): bool
    {
        if ($a === null || $b === null) {
            return false;
        }

        return $this->normalise($a) === $this->normalise($b);
    }

    public function isValid(string $iban): bool
    {
        $iban = $this->normalise($iban);
        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban) !== 1) {
            return false;
        }

        return substr($iban, 2, 2) === $this->checkDigits(substr($iban, 0, 2), substr($iban, 4));
    }

    public function fake(string $iban): string
    {
        $iban = $this->normalise($iban);
        $country = substr($iban, 0, 2);
        $bban = '';
        foreach (str_split(substr($iban, 4)) as $character) {
            $bban .= ctype_digit($character) ? (string) random_int(0, 9) : $character;
        }

        return $country . $this->checkDigits($country, $bban) . $bban;
    }

    private function checkDigits(string $country, string $bban): string
    {
        $digits = '';
        foreach (str_split($bban . $country . '00') as $character) {
            $digits .= ctype_digit($character) ? $character : (string) (ord($character) - 55);
        }
        $remainder = 0;
        foreach (str_split($digits, 7) as $chunk) {
            $remainder = (int) ($remainder . $chunk) % 97;
        }

        return sprintf('%02d', 98 - $remainder);
    }
}
