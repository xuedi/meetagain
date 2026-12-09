<?php declare(strict_types=1);

namespace Plugin\Association\Sepa;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Plugin\Association\Import\RejectedException;

final readonly class StatementReader
{
    public const array FORMATS = ['camt.053.001.02', 'camt.053.001.08'];

    private const string NAMESPACE_PREFIX = 'urn:iso:std:iso:20022:tech:xsd:';
    private const string NOT_PROVIDED = 'NOTPROVIDED';

    public function __construct(
        private Iban $iban,
    ) {}

    public function read(string $contents): Statement
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($contents, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $loaded ? $document->documentElement : null;
        $format = $root === null ? '' : substr((string) $root->namespaceURI, strlen(self::NAMESPACE_PREFIX));
        if ($root === null || !in_array($format, self::FORMATS, true)) {
            throw new RejectedException('association_admin_bank.error_unreadable');
        }

        $xpath = new DOMXPath($document);
        $account = null;
        $from = null;
        $to = null;
        $lines = [];
        foreach ($this->all($xpath, '//*[local-name()="Stmt"]') as $statement) {
            $iban = $this->iban->normalise($this->value($xpath, './*[local-name()="Acct"]/*[local-name()="Id"]/*[local-name()="IBAN"]', $statement));
            if ($account !== null && $iban !== $account) {
                throw new RejectedException('association_admin_bank.error_several_accounts');
            }
            $account = $iban;
            $from = $this->earliest($from, $this->date($this->value($xpath, './*[local-name()="FrToDt"]/*[local-name()="FrDtTm"]', $statement)));
            $to = $this->latest($to, $this->date($this->value($xpath, './*[local-name()="FrToDt"]/*[local-name()="ToDtTm"]', $statement)));
            foreach ($this->all($xpath, './*[local-name()="Ntry"]', $statement) as $entry) {
                array_push($lines, ...$this->entryLines($xpath, $entry, $iban));
            }
        }
        if ($account === null || $account === '') {
            throw new RejectedException('association_admin_bank.error_unreadable');
        }

        return new Statement($format, $account, $from, $to, $lines);
    }

    /**
     * @return list<StatementLine>
     */
    private function entryLines(DOMXPath $xpath, DOMElement $entry, string $ownIban): array
    {
        $entryAmount = $this->amount($this->value($xpath, './*[local-name()="Amt"]', $entry));
        $currency = $this->attribute($xpath, './*[local-name()="Amt"]', 'Ccy', $entry);
        $entrySign = $this->value($xpath, './*[local-name()="CdtDbtInd"]', $entry) === 'DBIT' ? -1 : 1;
        $reversal = $this->value($xpath, './*[local-name()="RvslInd"]', $entry) === 'true';
        $bookedOn = $this->date($this->value($xpath, './*[local-name()="BookgDt"]/*', $entry)) ?? new DateTimeImmutable('today');
        $valueOn = $this->date($this->value($xpath, './*[local-name()="ValDt"]/*', $entry));
        $reference = $this->nullable($this->value($xpath, './*[local-name()="AcctSvcrRef"]', $entry));

        $details = $this->all($xpath, './*[local-name()="NtryDtls"]/*[local-name()="TxDtls"]', $entry);
        if ($details === []) {
            return [new StatementLine($reference, $bookedOn, $valueOn, $entrySign * $entryAmount, $currency, null, null, null, null, null, null, $reversal)];
        }

        $lines = [];
        $split = count($details) > 1;
        foreach ($details as $index => $detail) {
            $amountText = $this->value($xpath, './*[local-name()="Amt"]', $detail);
            if ($amountText === '') {
                $amountText = $this->value($xpath, './*[local-name()="AmtDtls"]/*[local-name()="TxAmt"]/*[local-name()="Amt"]', $detail);
            }
            $amount = $amountText === '' || !$split ? $entryAmount : $this->amount($amountText);
            $sign = $this->value($xpath, './*[local-name()="CdtDbtInd"]', $detail);
            $sign = $sign === '' ? $entrySign : ($sign === 'DBIT' ? -1 : 1);
            [$name, $iban] = $this->counterparty($xpath, $detail, $ownIban, $sign);
            $detailReference = $this->nullable($this->value($xpath, './*[local-name()="Refs"]/*[local-name()="AcctSvcrRef"]', $detail));
            $lineReference = $detailReference ?? ($reference === null ? null : ($split ? $reference . '/' . ($index + 1) : $reference));
            $lines[] = new StatementLine(
                $lineReference,
                $bookedOn,
                $valueOn,
                $sign * $amount,
                $currency,
                $name,
                $iban,
                $this->remittance($xpath, $detail),
                $this->reference($this->value($xpath, './*[local-name()="Refs"]/*[local-name()="EndToEndId"]', $detail)),
                $this->reference($this->value($xpath, './*[local-name()="Refs"]/*[local-name()="MndtId"]', $detail)),
                $this->nullable($this->value($xpath, './*[local-name()="RtrInf"]/*[local-name()="Rsn"]/*[local-name()="Cd"]', $detail)),
                $reversal,
            );
        }

        return $lines;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function counterparty(DOMXPath $xpath, DOMElement $detail, string $ownIban, int $sign): array
    {
        $party = './*[local-name()="RltdPties"]/*[local-name()="%s"]%s';
        $ibanPath = '/*[local-name()="Id"]/*[local-name()="IBAN"]';
        $debtorIban = $this->iban->normalise($this->value($xpath, sprintf($party, 'DbtrAcct', $ibanPath), $detail));
        $creditorIban = $this->iban->normalise($this->value($xpath, sprintf($party, 'CdtrAcct', $ibanPath), $detail));
        $useDebtor = $sign > 0 ? $debtorIban !== $ownIban || $debtorIban === '' : $creditorIban === $ownIban;
        $role = $useDebtor ? 'Dbtr' : 'Cdtr';
        $name = $this->value($xpath, sprintf($party, $role, '/*[local-name()="Nm"]'), $detail);
        if ($name === '') {
            $name = $this->value($xpath, sprintf($party, $role, '/*[local-name()="Pty"]/*[local-name()="Nm"]'), $detail);
        }
        $iban = $useDebtor ? $debtorIban : $creditorIban;

        return [$this->nullable($name), $this->nullable($iban)];
    }

    private function remittance(DOMXPath $xpath, DOMElement $detail): ?string
    {
        $parts = [];
        foreach ($this->all($xpath, './*[local-name()="RmtInf"]/*[local-name()="Ustrd"]', $detail) as $line) {
            $parts[] = trim($line->textContent);
        }

        return $this->nullable(implode(' ', $parts));
    }

    /**
     * @return list<DOMElement>
     */
    private function all(DOMXPath $xpath, string $query, ?DOMElement $context = null): array
    {
        $elements = [];
        $nodes = $xpath->query($query, $context);
        foreach ($nodes === false ? [] : $nodes as $node) {
            if ($node instanceof DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }

    private function value(DOMXPath $xpath, string $query, ?DOMElement $context = null): string
    {
        $element = $this->all($xpath, $query, $context)[0] ?? null;

        return $element === null ? '' : trim($element->textContent);
    }

    private function attribute(DOMXPath $xpath, string $query, string $attribute, DOMElement $context): string
    {
        $element = $this->all($xpath, $query, $context)[0] ?? null;

        return $element === null ? '' : strtoupper($element->getAttribute($attribute));
    }

    private function amount(string $value): int
    {
        $value = trim($value);
        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $value, $match) !== 1) {
            throw new RejectedException('association_admin_bank.error_unreadable');
        }

        return ((int) $match[1] * 100) + (int) str_pad($match[2] ?? '0', 2, '0');
    }

    private function date(string $value): ?DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $value, $match) !== 1) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $match[0]);

        return $date === false ? null : $date;
    }

    private function reference(string $value): ?string
    {
        return $value === '' || $value === self::NOT_PROVIDED ? null : $value;
    }

    private function nullable(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function earliest(?DateTimeImmutable $current, ?DateTimeImmutable $candidate): ?DateTimeImmutable
    {
        return $current === null || $candidate !== null && $candidate < $current ? $candidate : $current;
    }

    private function latest(?DateTimeImmutable $current, ?DateTimeImmutable $candidate): ?DateTimeImmutable
    {
        return $current === null || $candidate !== null && $candidate > $current ? $candidate : $current;
    }
}
