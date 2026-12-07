<?php declare(strict_types=1);

namespace Plugin\Association\Sepa;

use Plugin\Association\Entity\SequenceType;
use Symfony\Component\String\UnicodeString;
use XMLWriter;

final readonly class Writer
{
    public const string FORMAT = 'pain.008.001.08';

    private const string NAMESPACE = 'urn:iso:std:iso:20022:tech:xsd:pain.008.001.08';
    private const string NOT_PROVIDED = 'NOTPROVIDED';
    private const int NAME_LENGTH = 70;
    private const int REMITTANCE_LENGTH = 140;
    private const array GERMAN = ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss'];

    public function __construct(
        private Iban $iban,
    ) {}

    public function write(Batch $batch): string
    {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->setIndentString('  ');
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('Document');
        $xml->writeAttribute('xmlns', self::NAMESPACE);
        $xml->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $xml->startElement('CstmrDrctDbtInitn');

        $xml->startElement('GrpHdr');
        $xml->writeElement('MsgId', $this->text($batch->messageId, 35));
        $xml->writeElement('CreDtTm', $batch->createdAt->format('Y-m-d\TH:i:s'));
        $xml->writeElement('NbOfTxs', (string) count($batch->transactions));
        $xml->writeElement('CtrlSum', $this->amount($this->sum($batch->transactions)));
        $xml->startElement('InitgPty');
        $xml->writeElement('Nm', $this->text($batch->creditorName, self::NAME_LENGTH));
        $xml->endElement();
        $xml->endElement();

        foreach ([SequenceType::First, SequenceType::Recurring] as $sequence) {
            $transactions = [];
            foreach ($batch->transactions as $transaction) {
                if ($transaction->sequence === $sequence) {
                    $transactions[] = $transaction;
                }
            }
            if ($transactions !== []) {
                $this->paymentInformation($xml, $batch, $sequence, $transactions);
            }
        }

        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    public function text(string $value, int $length): string
    {
        $value = strtr($value, self::GERMAN);
        $value = new UnicodeString($value)->ascii()->toString();
        $value = (string) preg_replace("/[^A-Za-z0-9\\/\\-?:().,'+ ]/", ' ', $value);
        $value = trim((string) preg_replace('/ {2,}/', ' ', $value));

        return substr($value === '' ? '-' : $value, 0, $length);
    }

    /**
     * @param list<Transaction> $transactions
     */
    private function paymentInformation(XMLWriter $xml, Batch $batch, SequenceType $sequence, array $transactions): void
    {
        $xml->startElement('PmtInf');
        $xml->writeElement('PmtInfId', $this->text($batch->messageId . '-' . $sequence->value, 35));
        $xml->writeElement('PmtMtd', 'DD');
        $xml->writeElement('BtchBookg', 'false');
        $xml->writeElement('NbOfTxs', (string) count($transactions));
        $xml->writeElement('CtrlSum', $this->amount($this->sum($transactions)));
        $xml->startElement('PmtTpInf');
        $xml->startElement('SvcLvl');
        $xml->writeElement('Cd', 'SEPA');
        $xml->endElement();
        $xml->startElement('LclInstrm');
        $xml->writeElement('Cd', 'CORE');
        $xml->endElement();
        $xml->writeElement('SeqTp', $sequence->value);
        $xml->endElement();
        $xml->writeElement('ReqdColltnDt', $batch->dueOn->format('Y-m-d'));
        $xml->startElement('Cdtr');
        $xml->writeElement('Nm', $this->text($batch->creditorName, self::NAME_LENGTH));
        $xml->endElement();
        $this->account($xml, 'CdtrAcct', $batch->creditorIban);
        $this->agent($xml, 'CdtrAgt', $batch->creditorBic);
        $xml->writeElement('ChrgBr', 'SLEV');
        $xml->startElement('CdtrSchmeId');
        $xml->startElement('Id');
        $xml->startElement('PrvtId');
        $xml->startElement('Othr');
        $xml->writeElement('Id', strtoupper(str_replace(' ', '', $batch->creditorId)));
        $xml->startElement('SchmeNm');
        $xml->writeElement('Prtry', 'SEPA');
        $xml->endElement();
        $xml->endElement();
        $xml->endElement();
        $xml->endElement();
        $xml->endElement();

        foreach ($transactions as $transaction) {
            $this->transaction($xml, $transaction);
        }
        $xml->endElement();
    }

    private function transaction(XMLWriter $xml, Transaction $transaction): void
    {
        $xml->startElement('DrctDbtTxInf');
        $xml->startElement('PmtId');
        $xml->writeElement('EndToEndId', $this->text($transaction->endToEndId, 35));
        $xml->endElement();
        $xml->startElement('InstdAmt');
        $xml->writeAttribute('Ccy', Scheme::CURRENCY);
        $xml->text($this->amount($transaction->amount));
        $xml->endElement();
        $xml->startElement('DrctDbtTx');
        $xml->startElement('MndtRltdInf');
        $xml->writeElement('MndtId', $transaction->mandateReference);
        $xml->writeElement('DtOfSgntr', $transaction->signedOn->format('Y-m-d'));
        $xml->endElement();
        $xml->endElement();
        $this->agent($xml, 'DbtrAgt', $transaction->debtorBic);
        $xml->startElement('Dbtr');
        $xml->writeElement('Nm', $this->text($transaction->debtorName, self::NAME_LENGTH));
        if ($transaction->city !== null && $transaction->city !== '') {
            $xml->startElement('PstlAdr');
            if ($transaction->street !== null && $transaction->street !== '') {
                $xml->writeElement('StrtNm', $this->text($transaction->street, self::NAME_LENGTH));
            }
            if ($transaction->postalCode !== null && $transaction->postalCode !== '') {
                $xml->writeElement('PstCd', $this->text($transaction->postalCode, 16));
            }
            $xml->writeElement('TwnNm', $this->text($transaction->city, 35));
            $xml->writeElement('Ctry', $this->iban->country($transaction->debtorIban));
            $xml->endElement();
        }
        $xml->endElement();
        $this->account($xml, 'DbtrAcct', $transaction->debtorIban);
        $xml->startElement('RmtInf');
        $xml->writeElement('Ustrd', $this->text($transaction->remittance, self::REMITTANCE_LENGTH));
        $xml->endElement();
        $xml->endElement();
    }

    private function account(XMLWriter $xml, string $element, string $iban): void
    {
        $xml->startElement($element);
        $xml->startElement('Id');
        $xml->writeElement('IBAN', $this->iban->normalise($iban));
        $xml->endElement();
        $xml->endElement();
    }

    private function agent(XMLWriter $xml, string $element, ?string $bic): void
    {
        $xml->startElement($element);
        $xml->startElement('FinInstnId');
        if ($bic !== null && $bic !== '') {
            $xml->writeElement('BICFI', strtoupper($bic));
        } else {
            $xml->startElement('Othr');
            $xml->writeElement('Id', self::NOT_PROVIDED);
            $xml->endElement();
        }
        $xml->endElement();
        $xml->endElement();
    }

    /**
     * @param list<Transaction> $transactions
     */
    private function sum(array $transactions): int
    {
        $sum = 0;
        foreach ($transactions as $transaction) {
            $sum += $transaction->amount;
        }

        return $sum;
    }

    private function amount(int $minorUnits): string
    {
        return sprintf('%d.%02d', intdiv($minorUnits, 100), $minorUnits % 100);
    }
}
