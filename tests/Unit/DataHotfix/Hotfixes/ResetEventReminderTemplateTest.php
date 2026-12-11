<?php declare(strict_types=1);

namespace Tests\Unit\DataHotfix\Hotfixes;

use App\DataHotfix\Hotfixes\ResetEventReminderTemplate;
use App\Enum\EmailType;
use Module\Email\Contract\TemplatesInterface;
use PHPUnit\Framework\TestCase;

class ResetEventReminderTemplateTest extends TestCase
{
    public function testResetsTheEventReminderTemplate(): void
    {
        // Arrange
        $templates = $this->createMock(TemplatesInterface::class);
        $templates->expects(static::once())->method('resetToDefault')->with(EmailType::EventReminder->value);

        // Act
        new ResetEventReminderTemplate($templates)->execute();
    }
}
