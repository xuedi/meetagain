<?php declare(strict_types=1);

namespace Plugin\Association\Sepa;

use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\Member;
use Symfony\Component\String\UnicodeString;

final readonly class Matcher
{
    private const array GERMAN = ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss'];

    public function __construct(
        private Iban $iban,
    ) {}

    public function decide(StatementLine $line, Candidates $candidates): Decision
    {
        $debit = $line->endToEndId === null ? null : $candidates->debits[$line->endToEndId] ?? null;
        if ($debit !== null) {
            $isReturn = $line->amount < 0 || $line->returnReason !== null && $line->reversal;

            return new Decision($isReturn ? Decision::RETURN : Decision::DEBIT, $debit);
        }
        if ($line->amount <= 0) {
            return new Decision(Decision::NONE);
        }

        $referenced = $this->referenced($line->remittance, $candidates->outstanding);
        if ($referenced !== []) {
            $payer = $referenced[0]['charge']->getPayer();
            foreach ([$referenced, $this->rowsOf($payer, $candidates->outstanding)] as $rows) {
                if ($this->sum($rows) === $line->amount) {
                    return new Decision(Decision::REFERENCE, null, $this->allocations($rows), $payer);
                }
            }
        }

        $payer = $line->counterpartyIban === null ? null : $candidates->payersByIban[$this->iban->normalise($line->counterpartyIban)] ?? null;
        $payer ??= $this->byName($line->counterpartyName, $candidates->members);
        if ($payer === null) {
            return new Decision(Decision::NONE);
        }
        $rows = $this->rowsOf($payer, $candidates->outstanding);
        foreach ($rows as $row) {
            if ($row['open'] === $line->amount) {
                return new Decision(Decision::SUGGESTION, null, $this->allocations([$row]), $payer);
            }
        }
        if ($rows !== [] && $this->sum($rows) === $line->amount) {
            return new Decision(Decision::SUGGESTION, null, $this->allocations($rows), $payer);
        }

        return new Decision(Decision::NONE);
    }

    public function nameKey(string $name): string
    {
        $ascii = new UnicodeString(strtr($name, self::GERMAN))->ascii()->lower()->toString();
        $words = preg_split('/[^a-z]+/', $ascii, -1, PREG_SPLIT_NO_EMPTY);
        $words = $words === false ? [] : $words;
        sort($words);

        return implode(' ', $words);
    }

    /**
     * @param list<array{charge: Charge, open: int}> $outstanding
     * @return list<array{charge: Charge, open: int}>
     */
    private function referenced(?string $remittance, array $outstanding): array
    {
        if ($remittance === null || $remittance === '') {
            return [];
        }
        $text = ' ' . strtoupper((string) preg_replace('/\s+/', ' ', $remittance)) . ' ';
        $referenced = [];
        $payer = null;
        foreach ($outstanding as $row) {
            $reference = strtoupper($row['charge']->getReference());
            $mentioned = preg_match('/(?<![A-Z0-9-])' . preg_quote($reference, '/') . '(?![A-Z0-9])/', $text) === 1;
            $samePayer = $payer === null || $row['charge']->getPayer() === $payer;
            if ($mentioned && $samePayer) {
                $payer = $row['charge']->getPayer();
                $referenced[] = $row;
            }
        }

        return $referenced;
    }

    /**
     * @param list<array{charge: Charge, open: int}> $outstanding
     * @return list<array{charge: Charge, open: int}>
     */
    private function rowsOf(Member $payer, array $outstanding): array
    {
        $rows = [];
        foreach ($outstanding as $row) {
            if ($row['charge']->getPayer() === $payer) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param list<Member> $members
     */
    private function byName(?string $name, array $members): ?Member
    {
        $key = $this->nameKey((string) $name);
        if ($key === '') {
            return null;
        }
        $found = null;
        foreach ($members as $member) {
            if ($this->nameKey($member->getFirstName() . ' ' . $member->getLastName()) !== $key) {
                continue;
            }
            if ($found !== null) {
                return null;
            }
            $found = $member->getPayer() ?? $member;
        }

        return $found;
    }

    /**
     * @param list<array{charge: Charge, open: int}> $rows
     */
    private function sum(array $rows): int
    {
        $sum = 0;
        foreach ($rows as $row) {
            $sum += $row['open'];
        }

        return $sum;
    }

    /**
     * @param list<array{charge: Charge, open: int}> $rows
     * @return list<array{charge: Charge, amount: int}>
     */
    private function allocations(array $rows): array
    {
        $allocations = [];
        foreach ($rows as $row) {
            $allocations[] = ['charge' => $row['charge'], 'amount' => $row['open']];
        }

        return $allocations;
    }
}
