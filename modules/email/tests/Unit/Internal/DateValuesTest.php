<?php declare(strict_types=1);

namespace Module\Email\Tests\Unit\Internal;

use DateTimeImmutable;
use Module\Email\Contract\DateFormatterInterface;
use Module\Email\Contract\DateText;
use Module\Email\Contract\DateValue;
use Module\Email\Internal\DateValues;
use PHPUnit\Framework\TestCase;

class DateValuesTest extends TestCase
{
    public function testEveryDateValueIsFormattedAndEverythingElseKept(): void
    {
        // Arrange
        $values = new DateValues($this->formatter());
        $context = [
            'title' => 'Picnic',
            'start' => DateValue::date(new DateTimeImmutable('2026-12-30 14:30')),
            'events' => [['at' => DateValue::time(new DateTimeImmutable('2026-12-30 09:15'))]],
        ];

        // Act
        $formatted = $values->format($context, 'de', 'member@example.org', '7');

        // Assert
        static::assertSame(
            [
                'title' => 'Picnic',
                'start' => 'date 2026-12-30 14:30 de member@example.org 7',
                'events' => [['at' => 'time 2026-12-30 09:15 de member@example.org 7']],
            ],
            $formatted,
        );
    }

    public function testADateTextHasEachPlaceholderReplaced(): void
    {
        // Arrange
        $values = new DateValues($this->formatter());
        $text = new DateText('<p><ma-date-0> and <ma-date-1></p>', [
            '<ma-date-0>' => DateValue::date(new DateTimeImmutable('2026-01-01')),
            '<ma-date-1>' => DateValue::dateTime(new DateTimeImmutable('2026-01-02 10:00')),
        ]);

        // Act
        $formatted = $values->format(['html' => $text], 'en', null, null);

        // Assert
        static::assertSame('<p>date 2026-01-01 00:00 en   and datetime 2026-01-02 10:00 en  </p>', $formatted['html']);
    }

    private function formatter(): DateFormatterInterface
    {
        $formatter = $this->createStub(DateFormatterInterface::class);
        $formatter
            ->method('format')
            ->willReturnCallback(static fn(DateValue $date, string $locale, ?string $recipient, ?string $scopeId): string => sprintf(
                '%s %s %s %s %s',
                $date->kind->value,
                $date->value->format('Y-m-d H:i'),
                $locale,
                (string) $recipient,
                (string) $scopeId,
            ));

        return $formatter;
    }
}
