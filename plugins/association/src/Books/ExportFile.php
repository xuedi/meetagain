<?php declare(strict_types=1);

namespace Plugin\Association\Books;

final readonly class ExportFile
{
    public function __construct(
        public string $name,
        public string $mimeType,
        public string $contents,
    ) {}
}
