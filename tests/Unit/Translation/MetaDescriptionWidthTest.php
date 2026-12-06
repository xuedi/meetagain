<?php declare(strict_types=1);

namespace Tests\Unit\Translation;

use App\Twig\PageMetaRuntime;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Yaml\Yaml;

class MetaDescriptionWidthTest extends TestCase
{
    private const array CATALOGUE_FOLDERS = [
        'translations',
        'modules/*/translations',
        'plugins/*/translations',
        'plugins/*/modules/*/translations',
    ];

    private const array FREE_TEXT_PLACEHOLDERS = ['%name%', '%title%', '%author%', '%city%'];

    public function testEveryHandWrittenMetaDescriptionFitsTheDescriptionCut(): void
    {
        // Arrange
        $catalogues = $this->catalogues();
        static::assertNotEmpty($catalogues);

        // Act
        $overlong = [];
        foreach ($catalogues as $path) {
            $parsed = Yaml::parseFile($path);
            foreach ($this->leaves(is_array($parsed) ? $parsed : [], '') as $key => $value) {
                $width = $this->renderedWidth($value);
                if ($this->isHandWrittenDescription($key, $value) && $width > PageMetaRuntime::DESCRIPTION_MAX_LENGTH) {
                    $overlong[] = sprintf('%s %s (%d)', $this->relativePath($path), $key, $width);
                }
            }
        }

        // Assert
        static::assertSame([], $overlong);
    }

    /**
     * @return list<string>
     */
    private function catalogues(): array
    {
        $paths = [];
        foreach (self::CATALOGUE_FOLDERS as $pattern) {
            foreach (glob($this->root() . '/' . $pattern, GLOB_ONLYDIR) ?: [] as $folder) {
                $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS));
                foreach ($files as $file) {
                    if ($file instanceof SplFileInfo && preg_match('/^messages\.[a-z_]+\.yaml$/', $file->getFilename()) === 1) {
                        $paths[] = $file->getPathname();
                    }
                }
            }
        }
        sort($paths);

        return $paths;
    }

    /**
     * @param array<array-key, mixed> $node
     * @return array<string, string>
     */
    private function leaves(array $node, string $prefix): array
    {
        $leaves = [];
        foreach ($node as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            if (is_array($value)) {
                $leaves += $this->leaves($value, $path);
            } elseif (is_string($value)) {
                $leaves[$path] = $value;
            }
        }

        return $leaves;
    }

    private function isHandWrittenDescription(string $key, string $value): bool
    {
        if (!str_contains($key, 'meta_description')) {
            return false;
        }

        foreach (self::FREE_TEXT_PLACEHOLDERS as $placeholder) {
            if (str_contains($value, $placeholder)) {
                return false;
            }
        }

        return true;
    }

    private function renderedWidth(string $value): int
    {
        $text = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return mb_strwidth(trim((string) preg_replace('/\s+/u', ' ', $text)));
    }

    private function relativePath(string $path): string
    {
        return substr($path, strlen($this->root()) + 1);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
