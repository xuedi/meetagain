<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Import;

use PHPUnit\Framework\TestCase;
use Plugin\Association\Import\Table;

class TableTest extends TestCase
{
    public function testKeysAreTheHeadersLowerCasedWithWhitespaceCollapsed(): void
    {
        // Act
        $keys = new Table([' Mitglieds-Nr ', "Telefon\t  privat", 'E-MAIL'], [])->keys();

        // Assert
        static::assertSame(['mitglieds-nr', 'telefon privat', 'e-mail'], $keys);
    }
}
