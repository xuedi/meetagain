<?php declare(strict_types=1);

namespace Tests\Unit\Template;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class DateLiteralTest extends TestCase
{
    private const string ALLOW_FILE = 'tests/templateDateAllow.txt';
    private const array MACHINE_FORMATS = ['U', 'YmdHis', 'Y', 'j', 'd'];

    public function testNoTemplatePrintsAFixedDateFormatToAReader(): void
    {
        // Arrange
        $project = dirname(__DIR__, 3);
        $allowed = [];
        foreach ($this->owners($project) as $owner) {
            foreach ($this->allowEntries($project, $owner) as $entry) {
                $allowed[] = $entry['path'];
            }
        }

        // Act
        $offenders = [];
        foreach ($this->owners($project) as $owner) {
            $root = $owner === '.' ? $project : $project . '/' . $owner;
            foreach ($this->templates($root . '/templates') as $file) {
                $path = substr($file, strlen($project) + 1);
                if ($this->isAllowed($path, $allowed)) {
                    continue;
                }
                array_push($offenders, ...$this->fixedFormats($file, $path));
            }
        }

        // Assert
        static::assertSame(
            [],
            $offenders,
            'Show a date with display_date, display_datetime or display_time; a frozen document goes into its owner\'s ' . self::ALLOW_FILE,
        );
    }

    public function testEveryAllowEntryNamesAnExistingPathAndAReason(): void
    {
        // Arrange
        $project = dirname(__DIR__, 3);

        // Act
        $broken = [];
        foreach ($this->owners($project) as $owner) {
            foreach ($this->allowEntries($project, $owner) as $entry) {
                $missingReason = $entry['reason'] === '';
                $missingPath = !file_exists($project . '/' . $entry['path']);
                if ($missingReason || $missingPath) {
                    $broken[] = $entry['line'];
                }
            }
        }

        // Assert
        static::assertSame([], $broken);
    }

    /**
     * @return list<string>
     */
    private function owners(string $project): array
    {
        $owners = ['.'];
        foreach (['plugins', 'modules'] as $parent) {
            foreach (glob($project . '/' . $parent . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
                $owners[] = $parent . '/' . basename($directory);
            }
        }

        return $owners;
    }

    /**
     * @return list<array{path: string, reason: string, line: string}>
     */
    private function allowEntries(string $project, string $owner): array
    {
        $file = ($owner === '.' ? $project : $project . '/' . $owner) . '/' . self::ALLOW_FILE;
        if (!is_file($file)) {
            return [];
        }

        $prefix = $owner === '.' ? '' : $owner . '/';
        $entries = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $parts = explode('//', $trimmed, 2);
            $entries[] = [
                'path' => $prefix . trim($parts[0]),
                'reason' => trim($parts[1] ?? ''),
                'line' => $owner . '/' . self::ALLOW_FILE . ': ' . $trimmed,
            ];
        }

        return $entries;
    }

    /**
     * @return list<string>
     */
    private function templates(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && str_ends_with($file->getFilename(), '.twig')) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    /**
     * @param list<string> $allowed
     */
    private function isAllowed(string $path, array $allowed): bool
    {
        foreach ($allowed as $entry) {
            if ($path === $entry || str_starts_with($path, rtrim($entry, '/') . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function fixedFormats(string $file, string $path): array
    {
        $found = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $index => $line) {
            preg_match_all('/\|\s*date\(\s*([\'"])(.*?)\1/', $line, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($matches as $match) {
                $format = $match[2][0];
                $before = substr($line, 0, $match[0][1]);
                if (!$this->isForReaders($format, $before)) {
                    continue;
                }
                $found[] = $path . ':' . ($index + 1) . ": |date('" . $format . "')";
            }
        }

        return $found;
    }

    private function isForReaders(string $format, string $before): bool
    {
        $machineFormat = in_array($format, self::MACHINE_FORMATS, true);
        $logTimestamp = str_contains($format, 's');
        $inAttribute = preg_match('/[\w:@-]+="[^"]*$/', $before) === 1;
        $inSet = preg_match('/\{%-?\s*set\s/', $before) === 1;

        return !$machineFormat && !$logTimestamp && !$inAttribute && !$inSet;
    }
}
