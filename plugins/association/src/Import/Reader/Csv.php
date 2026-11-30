<?php declare(strict_types=1);

namespace Plugin\Association\Import\Reader;

use Plugin\Association\Import\ReaderInterface;
use Plugin\Association\Import\RejectedException;
use Plugin\Association\Import\Table;

final readonly class Csv implements ReaderInterface
{
    private const string BOM = "\xEF\xBB\xBF";
    private const string FALLBACK_ENCODING = 'Windows-1252';
    private const array DELIMITERS = [';', ',', "\t"];
    private const int SNIFF_ROWS = 20;

    public function supports(string $contents): bool
    {
        return !str_contains($contents, "\0");
    }

    public function read(string $contents): array
    {
        $text = $this->utf8($contents);
        $handle = $this->stream($text);
        $delimiter = $this->delimiter($text);

        $rows = [];
        while (($fields = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $row = [];
            foreach ($fields as $field) {
                $row[] = trim((string) $field);
            }
            if (implode('', $row) === '') {
                continue;
            }

            $rows[] = $row;
            if (count($rows) > Table::READ_LIMIT) {
                fclose($handle);

                throw new RejectedException(Table::ERROR_TOO_MANY_ROWS, ['%max%' => Table::MAX_ROWS]);
            }
        }
        fclose($handle);

        return $rows;
    }

    private function utf8(string $contents): string
    {
        if (str_starts_with($contents, self::BOM)) {
            $contents = substr($contents, strlen(self::BOM));
        }
        if (!mb_check_encoding($contents, 'UTF-8')) {
            $converted = mb_convert_encoding($contents, 'UTF-8', self::FALLBACK_ENCODING);
            $contents = is_string($converted) ? $converted : '';
        }

        return (string) preg_replace('/\r(?!\n)/', "\n", $contents);
    }

    private function delimiter(string $text): string
    {
        $best = self::DELIMITERS[0];
        $bestScore = 0;
        foreach (self::DELIMITERS as $delimiter) {
            $handle = $this->stream($text);
            $score = 0;
            for ($row = 0; $row < self::SNIFF_ROWS; ++$row) {
                $fields = fgetcsv($handle, null, $delimiter, '"', '');
                if ($fields === false) {
                    break;
                }
                $score += count($fields) - 1;
            }
            fclose($handle);
            if ($score > $bestScore) {
                $best = $delimiter;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * @return resource
     */
    private function stream(string $text)
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RejectedException('association_admin_import.error_unreadable');
        }
        fwrite($handle, $text);
        rewind($handle);

        return $handle;
    }
}
