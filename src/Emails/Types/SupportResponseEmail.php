<?php declare(strict_types=1);

namespace App\Emails\Types;

use App\Emails\EmailAbstract;
use App\Emails\Guard\Rule\OutboundMailerNotBlocklistedRule;
use App\Emails\Guard\Rule\SupportRequestEmailVerifiedRule;
use App\Emails\MockSampleFactory;
use App\Entity\SupportRequest;
use App\Enum\EmailType;
use App\Service\Config\ConfigService;
use App\Service\Security\ContentSanitizer;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\DateValue;
use Module\Email\Contract\MailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

readonly class SupportResponseEmail extends EmailAbstract
{
    public function __construct(
        BlocklistInterface $blocklist,
        MockSampleFactory $samples,
        MailerInterface $mailer,
        private ConfigService $config,
        #[Autowire('%kernel.default_locale%')]
        private string $defaultLocale,
        private ContentSanitizer $sanitizer,
    ) {
        parent::__construct($blocklist, $samples, $mailer);
    }

    public function getIdentifier(): string
    {
        return EmailType::SupportResponse->value;
    }

    public function getTriggerLabel(): string
    {
        return 'admin_email_templates.trigger_support_response';
    }

    public function getDisplayMockData(string $locale): array
    {
        $sample = $this->samples->create($locale);

        return [
            'subject' => 'Re: your support request',
            'context' => [
                'name' => $sample->recipientName,
                'originalMessage' => $sample->messageText,
                'response' => $sample->responseText,
                'createdAt' => $sample->dates->createdAt,
                'host' => $sample->host,
                'lang' => $locale,
                'token' => str_repeat('0', 64),
            ],
        ];
    }

    public function getGuardRules(): array
    {
        return [
            new SupportRequestEmailVerifiedRule(),
            new OutboundMailerNotBlocklistedRule($this->blocklist, $this->config),
        ];
    }

    public function compose(array $context): array
    {
        /** @var SupportRequest $request */
        $request = $context['request'];

        $email = new TemplatedEmail();
        $email->from($this->config->getMailerAddress());
        $email->to((string) $request->getEmail());
        $locale = $request->getLocale() ?? $request->getRequester()?->getLocale() ?? $this->defaultLocale;
        $email->locale($locale);
        $email->context([
            'lang' => $locale,
            'token' => (string) $request->getToken(),
            'name' => $request->getRequesterLabel(),
            'originalMessage' => $this->sanitizer->toPlainText($request->getMessage()),
            'response' => $this->sanitizer->toPlainText((string) $context['response']),
            'createdAt' => DateValue::dateTime($request->getCreatedAt()),
        ]);

        return [$email];
    }
}
