<?php declare(strict_types=1);

namespace App\Anonymization\Anonymizer;

use App\Anonymization\AnonymizerInterface;
use App\Anonymization\Context;
use App\DependencyInjection\SeesInactivePlugins;
use App\Publisher\PluginSettings\Secrets;
use App\Service\Security\SecretBox;
use App\Service\Security\SecretBoxConsumerInterface;
use App\Service\Security\SecretBoxException;
use Override;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

#[SeesInactivePlugins]
readonly class SecretsAnonymizer implements AnonymizerInterface
{
    /**
     * @param iterable<SecretBoxConsumerInterface> $consumers
     */
    public function __construct(
        private Secrets $pluginSettings,
        #[AutowireIterator(SecretBoxConsumerInterface::class)]
        private iterable $consumers,
        private SecretBox $box,
    ) {}

    #[Override]
    public function getOrder(): int
    {
        return 100;
    }

    #[Override]
    public function getClaims(): array
    {
        return [];
    }

    #[Override]
    public function anonymize(Context $context): void
    {
        $context->report(sprintf('plugin settings secrets dropped: %d', $this->pluginSettings->forget()));

        $sealedElsewhere = [];
        foreach ($this->consumers as $consumer) {
            try {
                $consumer->reencrypt($this->box, $this->box, false);
            } catch (SecretBoxException) {
                $sealedElsewhere[] = $consumer->getKey();
            }
        }

        if ($sealedElsewhere !== []) {
            throw new SecretBoxException(sprintf('These holders keep values this instance key cannot open; their anonymizer must drop or re-seal them: %s', implode(
                ', ',
                $sealedElsewhere,
            )));
        }

        $context->report('every sealed value opens under this instance key');
    }
}
