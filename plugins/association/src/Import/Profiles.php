<?php declare(strict_types=1);

namespace Plugin\Association\Import;

use DateTimeImmutable;
use Plugin\Association\Import\Profile\Generic;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

readonly class Profiles
{
    private const int HEADER_MIN_MATCHES = 2;
    private const string GUARDED_FORMULA = '/^\'[=+\-@\t\r]/';

    /**
     * @param iterable<ProfileInterface> $profiles
     */
    public function __construct(
        #[AutowireIterator(ProfileInterface::class)]
        private iterable $profiles,
    ) {}

    /**
     * @return list<string>
     */
    public function knownHeaders(): array
    {
        $headers = [];
        foreach ($this->profiles as $profile) {
            foreach (array_keys($profile->vocabulary()) as $header) {
                $headers[$header] = true;
            }
        }

        return array_keys($headers);
    }

    /**
     * @param list<list<string|DateTimeImmutable>> $grid
     */
    public function table(array $grid): Table
    {
        if ($grid === []) {
            throw new RejectedException('association_admin_import.error_empty');
        }

        $headerIndex = $this->headerIndex($grid);
        $body = array_slice($grid, $headerIndex + 1);
        if (count($body) > Table::MAX_ROWS) {
            throw new RejectedException(Table::ERROR_TOO_MANY_ROWS, ['%max%' => Table::MAX_ROWS]);
        }

        $width = $this->width($grid[$headerIndex], $body);
        $rows = [];
        foreach ($body as $row) {
            $rows[] = $this->fit($row, $width);
        }

        return new Table($this->texts($this->fit($grid[$headerIndex], $width)), $rows);
    }

    public function detect(Table $table): ProfileInterface
    {
        foreach ($this->profiles as $profile) {
            if ($profile->matches($table)) {
                return $profile;
            }
        }

        return new Generic();
    }

    public function find(string $key): ?ProfileInterface
    {
        foreach ($this->profiles as $profile) {
            if ($profile->getKey() === $key) {
                return $profile;
            }
        }

        return null;
    }

    /**
     * @return list<Field>
     */
    public function suggest(ProfileInterface $profile, Table $table): array
    {
        $vocabulary = $profile->vocabulary();
        $taken = [];
        $mapping = [];
        foreach ($table->keys() as $key) {
            $field = $vocabulary[$key] ?? Field::Ignore;
            if (isset($taken[$field->value])) {
                $field = Field::Ignore;
            }
            if ($field !== Field::Ignore) {
                $taken[$field->value] = true;
            }
            $mapping[] = $field;
        }

        return $mapping;
    }

    /**
     * @param list<list<string|DateTimeImmutable>> $grid
     */
    private function headerIndex(array $grid): int
    {
        $known = array_flip($this->knownHeaders());
        foreach (array_slice($grid, 0, Table::HEADER_SCAN_ROWS) as $index => $row) {
            $matches = 0;
            foreach (new Table($this->texts($row), [])->keys() as $key) {
                if (isset($known[$key])) {
                    ++$matches;
                }
            }
            if ($matches >= self::HEADER_MIN_MATCHES) {
                return $index;
            }
        }

        return 0;
    }

    /**
     * @param list<string|DateTimeImmutable> $header
     * @param list<list<string|DateTimeImmutable>> $body
     */
    private function width(array $header, array $body): int
    {
        $width = 0;
        foreach ([$header, ...$body] as $row) {
            foreach ($row as $index => $cell) {
                if ($cell !== '' && $index >= $width) {
                    $width = $index + 1;
                }
            }
        }

        return $width;
    }

    /**
     * @param list<string|DateTimeImmutable> $row
     * @return list<string|DateTimeImmutable>
     */
    private function fit(array $row, int $width): array
    {
        $cells = [];
        for ($index = 0; $index < $width; ++$index) {
            $cell = $row[$index] ?? '';
            $cells[] = is_string($cell) && preg_match(self::GUARDED_FORMULA, $cell) === 1 ? substr($cell, 1) : $cell;
        }

        return $cells;
    }

    /**
     * @param list<string|DateTimeImmutable> $cells
     * @return list<string>
     */
    private function texts(array $cells): array
    {
        $texts = [];
        foreach ($cells as $cell) {
            $texts[] = $cell instanceof DateTimeImmutable ? $cell->format('Y-m-d') : $cell;
        }

        return $texts;
    }
}
