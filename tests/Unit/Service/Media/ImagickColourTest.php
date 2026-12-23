<?php declare(strict_types=1);

namespace Tests\Unit\Service\Media;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class ImagickColourTest extends TestCase
{
    private const string NAMED_COLOUR = '~(?:new\s+\\\\?ImagickPixel|->set\w*Colou?r)\(\s*[\'"][a-z]+\d*[\'"]~i';

    public function testNoImageCodeLooksAColourUpByName(): void
    {
        // Arrange
        $root = dirname(__DIR__, 4);
        $sources = new Finder()
            ->files()
            ->in([$root . '/src', $root . '/modules', $root . '/plugins'])
            ->exclude(['tests', 'vendor', 'node_modules'])
            ->name('*.php')
            ->contains('Imagick');

        // Act
        $offenders = [];
        foreach ($sources as $file) {
            if (preg_match(self::NAMED_COLOUR, $file->getContents()) === 1) {
                $offenders[] = $file->getPathname();
            }
        }

        // Assert
        self::assertGreaterThan(0, $sources->count());
        self::assertSame(
            [],
            $offenders,
            'ImageMagick 6 looks names up in a table its threads share, and the lookup fails under load: write the colour as #RRGGBB.',
        );
    }
}
