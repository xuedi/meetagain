<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Sepa;

use PHPUnit\Framework\TestCase;
use Plugin\Association\Import\RejectedException;
use Plugin\Association\Sepa\Iban;
use Plugin\Association\Sepa\StatementLine;
use Plugin\Association\Sepa\StatementReader;

class StatementReaderTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/sepa/';

    public function testAVersion08StatementIsReadWithBatchesSplitIntoTheirTransactions(): void
    {
        // Act
        $statement = new StatementReader(new Iban())->read((string) file_get_contents(self::FIXTURES . 'camt.053.001.08.xml'));

        // Assert
        static::assertSame('camt.053.001.08', $statement->format);
        static::assertSame('DE89370400440532013000', $statement->account);
        static::assertSame(['2026-03-01', '2026-03-31'], [$statement->fromOn?->format('Y-m-d'), $statement->toOn?->format('Y-m-d')]);
        static::assertSame([18000, -12300, 11540, 10000], array_map(static fn(StatementLine $line): int => $line->amount, $statement->lines));
        [$transfer, $return, $first, $second] = $statement->lines;
        static::assertSame('Marion Dahl', $transfer->counterpartyName);
        static::assertSame('DE02200505501015871393', $transfer->counterpartyIban);
        static::assertSame('Beitrag JCM-12-2026', $transfer->remittance);
        static::assertNull($transfer->endToEndId);
        static::assertSame('JCM-20260302-56', $return->endToEndId);
        static::assertSame('JCM-56-M1', $return->mandateReference);
        static::assertSame('AM04', $return->returnReason);
        static::assertSame('Kinder Beitrag', $first->remittance);
        static::assertSame(['HASPA202603120003/1', 'HASPA202603120003/2'], [$first->bankReference, $second->bankReference]);
        static::assertNotSame($first->fingerprint(), $second->fingerprint());
    }

    public function testAVersion02StatementReadsTheSameTransfer(): void
    {
        // Act
        $statement = new StatementReader(new Iban())->read((string) file_get_contents(self::FIXTURES . 'camt.053.001.02.xml'));

        // Assert
        static::assertSame('camt.053.001.02', $statement->format);
        static::assertSame('DE89370400440532013000', $statement->account);
        static::assertCount(1, $statement->lines);
        static::assertSame(18000, $statement->lines[0]->amount);
        static::assertSame('Marion Dahl', $statement->lines[0]->counterpartyName);
        static::assertSame('Beitrag JCM-12-2026', $statement->lines[0]->remittance);
    }

    public function testAnythingButCamt053IsRefused(): void
    {
        // Arrange
        $this->expectException(RejectedException::class);
        $this->expectExceptionMessage('association_admin_bank.error_unreadable');

        // Act
        new StatementReader(new Iban())->read('<Document xmlns="urn:iso:std:iso:20022:tech:xsd:pain.008.001.08"/>');
    }
}
