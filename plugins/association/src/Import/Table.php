<?php declare(strict_types=1);

namespace Plugin\Association\Import;

use DateTimeImmutable;

final readonly class Table
{
    public const int MAX_ROWS = 5_000;
    public const int HEADER_SCAN_ROWS = 10;
    public const int READ_LIMIT = self::MAX_ROWS + self::HEADER_SCAN_ROWS;
    public const string ERROR_TOO_MANY_ROWS = 'association_admin_import.error_too_many_rows';

    /**
     * @param list<string> $header
     * @param list<list<string|DateTimeImmutable>> $rows
     */
    public function __construct(
        public array $header,
        public array $rows,
    ) {}

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        $keys = [];
        foreach ($this->header as $header) {
            $keys[] = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $header)));
        }

        return $keys;
    }
}
