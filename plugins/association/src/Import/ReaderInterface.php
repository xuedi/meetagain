<?php declare(strict_types=1);

namespace Plugin\Association\Import;

use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Turns the bytes of one file format into its non-empty rows of trimmed cells, a date cell as a date. A file it
 * cannot read, or one longer than Table::READ_LIMIT rows, is refused with a RejectedException.
 */
#[AutoconfigureTag]
interface ReaderInterface
{
    public function supports(string $contents): bool;

    /**
     * @return list<list<string|DateTimeImmutable>>
     */
    public function read(string $contents): array;
}
