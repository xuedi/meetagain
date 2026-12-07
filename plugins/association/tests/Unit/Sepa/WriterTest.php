<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Sepa;

use DateTimeImmutable;
use DOMDocument;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\SequenceType;
use Plugin\Association\Sepa\Batch;
use Plugin\Association\Sepa\Iban;
use Plugin\Association\Sepa\Transaction;
use Plugin\Association\Sepa\Writer;

class WriterTest extends TestCase
{
    private const string SCHEMA = __DIR__ . '/../../Fixtures/sepa/pain.008.001.08.xsd';

    public function testTheFileValidatesAgainstThePain00800108Schema(): void
    {
        // Arrange
        $document = new DOMDocument();

        // Act
        $document->loadXML($this->file());
        $valid = $document->schemaValidate(self::SCHEMA);

        // Assert
        static::assertTrue($valid);
    }

    public function testEachSequenceTypeGetsItsOwnPaymentBlockWithItsTotal(): void
    {
        // Act
        $xml = simplexml_load_string($this->file());

        // Assert
        static::assertNotFalse($xml);
        $xml->registerXPathNamespace('p', 'urn:iso:std:iso:20022:tech:xsd:pain.008.001.08');
        static::assertSame(['3', '42556.50'], [(string) $xml->xpath('//p:GrpHdr/p:NbOfTxs')[0], (string) $xml->xpath('//p:GrpHdr/p:CtrlSum')[0]]);
        static::assertSame(['FRST', 'RCUR'], array_map('strval', $xml->xpath('//p:PmtInf/p:PmtTpInf/p:SeqTp')));
        static::assertSame('false', (string) $xml->xpath('//p:PmtInf/p:BtchBookg')[0]);
        static::assertSame('NOTPROVIDED', (string) $xml->xpath('//p:DrctDbtTxInf[1]//p:DbtrAgt//p:Othr/p:Id')[0]);
    }

    public function testNamesAreWrittenInTheSepaCharacterSet(): void
    {
        // Act
        $xml = $this->file();

        // Assert
        static::assertStringContainsString('<Nm>Juergen Lueders</Nm>', $xml);
        static::assertStringContainsString('<Nm>Judo-Club Moewe Hamburg</Nm>', $xml);
    }

    private function file(): string
    {
        $due = new DateTimeImmutable('2026-03-02');

        return new Writer(new Iban())->write(new Batch(
            'JCM-20260216-1',
            new DateTimeImmutable('2026-02-16 10:00:00'),
            'Judo-Club Möwe Hamburg',
            'DE89370400440532013000',
            'COBADEFFXXX',
            'DE98ZZZ09999999999',
            $due,
            [
                new Transaction(
                    'JCM-20260302-3',
                    18000,
                    'JCM-3-M1',
                    new DateTimeImmutable('2014-01-20'),
                    SequenceType::Recurring,
                    'Jürgen Lüders',
                    'DE02200505501015871393',
                    null,
                    'JCM-3-2026',
                ),
                new Transaction(
                    'JCM-20260302-33',
                    4237550,
                    'JCM-33-M2',
                    new DateTimeImmutable('2025-11-10'),
                    SequenceType::First,
                    'Anita Cruz',
                    'DE89370400440532013000',
                    'COBADEFFXXX',
                    'JCM-33-2026',
                    'Krausestraße 10',
                    '22049',
                    'Hamburg',
                ),
                new Transaction(
                    'JCM-20260302-7',
                    100,
                    'JCM-7-M1',
                    new DateTimeImmutable('2014-01-20'),
                    SequenceType::Recurring,
                    'Uwe Rathjen',
                    'CH9300762011623852957',
                    null,
                    'JCM-7-2026',
                    'Seestrasse 1',
                    '8000',
                    'Zürich',
                ),
            ],
        ));
    }
}
