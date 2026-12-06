<?php declare(strict_types=1);

namespace Tests\Unit\DataHotfix\Hotfixes;

use App\DataHotfix\Hotfixes\ResetVerificationRequestTemplate;
use App\Enum\EmailType;
use Module\Email\Contract\TemplatesInterface;
use PHPUnit\Framework\TestCase;

class ResetVerificationRequestTemplateTest extends TestCase
{
    public function testResetsTheVerificationRequestTemplate(): void
    {
        // Arrange
        $templates = $this->createMock(TemplatesInterface::class);
        $templates->expects(static::once())->method('resetToDefault')->with(EmailType::VerificationRequest->value);

        // Act
        new ResetVerificationRequestTemplate($templates)->execute();
    }
}
