<?php declare(strict_types=1);

namespace Tests\Unit\Anonymization\Anonymizer;

use App\Anonymization\Anonymizer\SecretsAnonymizer;
use App\Anonymization\Context;
use App\Publisher\PluginSettings\Secrets;
use App\Service\Admin\PluginSettingsService;
use App\Service\Security\SecretBox;
use App\Service\Security\SecretBoxConsumerInterface;
use App\Service\Security\SecretBoxException;
use Tests\Unit\Anonymization\AnonymizerTestCase;

final class SecretsAnonymizerTest extends AnonymizerTestCase
{
    public function testARunEndsQuietlyWhenEveryHolderOpensUnderTheInstanceKey(): void
    {
        // Arrange
        $consumer = $this->createMock(SecretBoxConsumerInterface::class);
        $consumer
            ->expects($this->once())
            ->method('reencrypt')
            ->with(self::anything(), self::anything(), false)
            ->willReturn(['reencrypted' => 0, 'current' => 2]);
        $lines = [];

        // Act
        $this->subject([$consumer])->anonymize($this->reportingTo($lines));

        // Assert
        self::assertContains('every sealed value opens under this instance key', $lines);
    }

    public function testAHolderLeftUnderAnotherKeyFailsTheRunByName(): void
    {
        // Arrange
        $readable = $this->createStub(SecretBoxConsumerInterface::class);
        $readable->method('getKey')->willReturn('readable.label');
        $sealedElsewhere = $this->createStub(SecretBoxConsumerInterface::class);
        $sealedElsewhere->method('getKey')->willReturn('sealed_elsewhere.label');
        $sealedElsewhere->method('reencrypt')->willThrowException(new SecretBoxException('cannot open'));

        // Assert
        $this->expectException(SecretBoxException::class);
        $this->expectExceptionMessageMatches('/: sealed_elsewhere\.label$/');

        // Act
        $this->subject([$readable, $sealedElsewhere])->anonymize($this->context());
    }

    /**
     * @param list<SecretBoxConsumerInterface> $consumers
     */
    private function subject(array $consumers): SecretsAnonymizer
    {
        return new SecretsAnonymizer(
            new Secrets(new PluginSettingsService([]), []),
            $consumers,
            new SecretBox(base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES))),
        );
    }

    /**
     * @param list<string> $lines
     */
    private function reportingTo(array &$lines): Context
    {
        return new Context(self::HASH, static function (string $line) use (&$lines): void {
            $lines[] = $line;
        });
    }
}
