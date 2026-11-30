<?php declare(strict_types=1);

namespace Plugin\Association\Import\Reader;

use DateTimeImmutable;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\TextRunCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Reader;
use Plugin\Association\Import\ReaderInterface;
use Plugin\Association\Import\RejectedException;
use Plugin\Association\Import\Table;

final readonly class Xlsx implements ReaderInterface
{
    private const string SIGNATURE = "PK\x03\x04";
    private const string ERROR_UNREADABLE = 'association_admin_import.error_unreadable';
    private const float LARGEST_EXACT_INTEGER = 1e15;

    public function supports(string $contents): bool
    {
        return str_starts_with($contents, self::SIGNATURE);
    }

    public function read(string $contents): array
    {
        $path = tempnam(sys_get_temp_dir(), 'association-import-');
        if ($path === false || file_put_contents($path, $contents) === false) {
            throw new RejectedException(self::ERROR_UNREADABLE);
        }

        $reader = new Reader();
        try {
            $reader->open($path);

            return $this->firstSheet($reader);
        } catch (OpenSpoutException) {
            throw new RejectedException(self::ERROR_UNREADABLE);
        } finally {
            $reader->close();
            unlink($path);
        }
    }

    /**
     * @return list<list<string|DateTimeImmutable>>
     */
    private function firstSheet(Reader $reader): array
    {
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells = $this->cells($row);
                if ($this->isEmpty($cells)) {
                    continue;
                }

                $rows[] = $cells;
                if (count($rows) > Table::READ_LIMIT) {
                    throw new RejectedException(Table::ERROR_TOO_MANY_ROWS, ['%max%' => Table::MAX_ROWS]);
                }
            }

            break;
        }

        return $rows;
    }

    /**
     * @return list<string|DateTimeImmutable>
     */
    private function cells(Row $row): array
    {
        $cells = [];
        for ($index = 0; $index < $row->getNumCells(); ++$index) {
            $cell = $row->cells[$index] ?? null;
            $cells[] = $cell === null ? '' : $this->value($cell);
        }

        return $cells;
    }

    private function value(Cell $cell): string|DateTimeImmutable
    {
        if ($cell instanceof TextRunCell) {
            return trim($cell->getStringValue());
        }
        $value = $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue();

        return match (true) {
            $value instanceof DateTimeInterface => DateTimeImmutable::createFromInterface($value),
            is_string($value) => trim($value),
            is_int($value) => (string) $value,
            is_float($value) => $this->number($value),
            is_bool($value) => $value ? '1' : '0',
            default => '',
        };
    }

    private function number(float $value): string
    {
        $isWhole = floor($value) === $value && abs($value) < self::LARGEST_EXACT_INTEGER;

        return $isWhole ? (string) (int) $value : (string) $value;
    }

    /**
     * @param list<string|DateTimeImmutable> $cells
     */
    private function isEmpty(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== '') {
                return false;
            }
        }

        return true;
    }
}
