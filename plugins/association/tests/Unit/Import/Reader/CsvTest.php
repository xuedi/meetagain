<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Import\Reader;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Import\Reader\Csv;
use Plugin\Association\Import\RejectedException;
use Plugin\Association\Import\Table;

class CsvTest extends TestCase
{
    public static function delimiterProvider(): iterable
    {
        yield 'semicolon' => [';'];
        yield 'comma' => [','];
        yield 'tab' => ["\t"];
    }

    #[DataProvider('delimiterProvider')]
    public function testTheDelimiterIsSniffed(string $delimiter): void
    {
        // Arrange
        $contents = implode($delimiter, ['Nr', 'Vorname', 'Nachname']) . "\n" . implode($delimiter, ['1', 'Erika', 'Muster']) . "\n";

        // Act
        $rows = new Csv()->read($contents);

        // Assert
        static::assertSame(
            [
                ['Nr', 'Vorname', 'Nachname'],
                ['1',  'Erika',   'Muster'],
            ],
            $rows,
        );
    }

    public function testAUtf8ByteOrderMarkIsStripped(): void
    {
        // Act
        $rows = new Csv()->read("\xEF\xBB\xBFNr;Name\n1;Jürgen\n");

        // Assert
        static::assertSame([['Nr', 'Name'], ['1', 'Jürgen']], $rows);
    }

    public function testAFileThatIsNotUtf8IsReadAsWindows1252(): void
    {
        // Arrange
        $contents = "Nr;Name;Stra\xDFe\n1;J\xFCrgen M\xFCller;Hauptstra\xDFe 5\n";

        // Act
        $rows = new Csv()->read($contents);

        // Assert
        static::assertSame(
            [
                ['Nr', 'Name',          'Straße'],
                ['1',  'Jürgen Müller', 'Hauptstraße 5'],
            ],
            $rows,
        );
    }

    public function testQuotedCellsKeepTheirDelimitersAndLineBreaks(): void
    {
        // Arrange
        $contents = "Nr;Name;Bemerkung\r\n1;\"Muster; Erika\";\"erste Zeile\r\nzweite \"\"Zeile\"\"\"\r\n";

        // Act
        $rows = new Csv()->read($contents);

        // Assert
        static::assertSame(
            [
                ['Nr', 'Name',          'Bemerkung'],
                ['1',  'Muster; Erika', "erste Zeile\r\nzweite \"Zeile\""],
            ],
            $rows,
        );
    }

    public function testEmptyRowsAreSkippedAndCellsTrimmed(): void
    {
        // Act
        $rows = new Csv()->read("Nr;Name\n\n;;\n 1 ; Erika \n");

        // Assert
        static::assertSame([['Nr', 'Name'], ['1', 'Erika']], $rows);
    }

    public function testAFileBeyondTheReadLimitIsRefused(): void
    {
        // Arrange
        $contents = "Nr;Name\n" . str_repeat("1;Erika\n", Table::READ_LIMIT);

        // Act & Assert
        $this->expectException(RejectedException::class);
        $this->expectExceptionMessage(Table::ERROR_TOO_MANY_ROWS);
        new Csv()->read($contents);
    }

    public function testABinaryFileIsNotACsv(): void
    {
        // Act & Assert
        static::assertFalse(new Csv()->supports("PK\x03\x04\0\0"));
        static::assertTrue(new Csv()->supports("Nr;Name\n"));
    }
}
