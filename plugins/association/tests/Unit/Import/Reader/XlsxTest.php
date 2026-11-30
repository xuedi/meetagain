<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Import\Reader;

use DateTimeImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Import\Reader\Xlsx;
use Plugin\Association\Import\RejectedException;

class XlsxTest extends TestCase
{
    public function testTheFirstSheetIsReadWithDateCellsAsDates(): void
    {
        // Arrange
        $contents = $this->workbook([
            ['Mitgliederliste', '', ''],
            [],
            ['Mitgliedsnummer', 'Nachname', 'Eintrittsdatum'],
            [17, ' Muster ', new DateTimeImmutable('2019-04-01')],
            [18.0, 'Weg', '01.05.2020'],
        ]);

        // Act
        $rows = new Xlsx()->read($contents);

        // Assert
        static::assertSame(['Mitgliederliste', '', ''], $rows[0]);
        static::assertSame(['Mitgliedsnummer', 'Nachname', 'Eintrittsdatum'], $rows[1]);
        static::assertSame(['17', 'Muster'], array_slice($rows[2], 0, 2));
        static::assertInstanceOf(DateTimeImmutable::class, $rows[2][2]);
        static::assertSame('2019-04-01', $rows[2][2]->format('Y-m-d'));
        static::assertSame(['18', 'Weg', '01.05.2020'], $rows[3]);
        static::assertCount(4, $rows);
    }

    public function testABrokenWorkbookIsRefused(): void
    {
        // Act & Assert
        $this->expectException(RejectedException::class);
        new Xlsx()->read("PK\x03\x04 not a workbook");
    }

    public function testOnlyAZipArchiveIsAWorkbook(): void
    {
        // Act & Assert
        static::assertTrue(new Xlsx()->supports($this->workbook([['Nr']])));
        static::assertFalse(new Xlsx()->supports("Nr;Name\n"));
    }

    /**
     * @param list<list<string|int|float|DateTimeImmutable>> $rows
     */
    private function workbook(array $rows): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx-test-');
        $writer = new Writer();
        $writer->openToFile($path);
        $dateStyle = new Style()->withFormat('dd.mm.yyyy');
        foreach ($rows as $values) {
            $cells = [];
            foreach ($values as $value) {
                $cells[] = Cell::fromValue($value, $value instanceof DateTimeImmutable ? $dateStyle : null);
            }
            $writer->addRow(new Row($cells));
        }
        $writer->close();
        $contents = (string) file_get_contents($path);
        unlink($path);

        return $contents;
    }
}
