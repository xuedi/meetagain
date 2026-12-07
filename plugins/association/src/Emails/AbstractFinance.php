<?php declare(strict_types=1);

namespace Plugin\Association\Emails;

use App\Emails\EmailAbstract;
use App\Emails\Guard\Rule\OutboundMailerNotBlocklistedRule;
use App\Emails\MockSample;
use App\Emails\MockSampleFactory;
use App\Service\Config\ConfigService;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\MailerInterface;
use Override;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;

abstract readonly class AbstractFinance extends EmailAbstract
{
    public function __construct(
        BlocklistInterface $blocklist,
        MockSampleFactory $samples,
        MailerInterface $mailer,
        private ConfigService $config,
    ) {
        parent::__construct($blocklist, $samples, $mailer);
    }

    #[Override]
    public function getDisplayMockData(string $locale): array
    {
        $sample = $this->samples->create($locale);

        return [
            'subject' => TemplateProvider::SUBJECTS['en'][$this->getIdentifier()],
            'context' => [
                'name' => $sample->recipientName,
                'association' => $sample->originName,
                ...$this->mock($sample),
                'host' => $sample->host,
                'lang' => $locale,
            ],
        ];
    }

    #[Override]
    public function getGuardRules(): array
    {
        return [new OutboundMailerNotBlocklistedRule($this->blocklist, $this->config)];
    }

    #[Override]
    public function compose(array $context): array
    {
        $address = trim((string) ($context['address'] ?? ''));
        if ($address === '' || $this->blocklist->isBlocked($address)) {
            return [];
        }
        $locale = (string) $context['locale'];
        /** @var array<string, mixed> $vars */
        $vars = $context['vars'];

        $email = new TemplatedEmail();
        $email->from($this->config->getMailerAddress());
        $email->to($address);
        $email->locale($locale);
        $email->context([...$vars, 'lang' => $locale]);

        return [$email];
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function mock(MockSample $sample): array;
}
