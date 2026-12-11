<?php declare(strict_types=1);

namespace Tests\Unit\Anonymization\Anonymizer;

use App\Anonymization\Anonymizer\PublishedContentAnonymizer;
use Tests\Unit\Anonymization\AnonymizerTestCase;

final class PublishedContentAnonymizerTest extends AnonymizerTestCase
{
    public function testEveryClaimedColumnIsWritten(): void
    {
        // Arrange
        $subject = new PublishedContentAnonymizer($this->scrubber());

        // Act
        $subject->anonymize($this->context());

        // Assert
        $this->assertEveryClaimIsActedOn($subject);
    }

    public function testAnEventsMeetingLinkBecomesAPlaceholderHttpsLink(): void
    {
        // Arrange
        $subject = new PublishedContentAnonymizer($this->scrubber());

        // Act
        $subject->anonymize($this->context());

        // Assert
        [$sql, $params] = $this->statementsOn('event')[0];
        static::assertSame('UPDATE `event` SET `online_url` = CONCAT(:placeholder, id) WHERE online_url IS NOT NULL', $sql);
        static::assertSame(PublishedContentAnonymizer::ONLINE_URL_PLACEHOLDER, $params['placeholder']);
        static::assertStringStartsWith('https://', $params['placeholder']);
    }
}
