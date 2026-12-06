<?php declare(strict_types=1);

namespace App\Emails\Types;

use App\Emails\EmailAbstract;
use App\Emails\Guard\Rule\OutboundMailerNotBlocklistedRule;
use App\Emails\Guard\Rule\SupportRequestPresentRule;
use App\Emails\MockSampleFactory;
use App\Entity\SupportRequest;
use App\Enum\EmailType;
use App\Enum\SupportAudience;
use App\Service\Config\ConfigService;
use App\Service\Security\ContentSanitizer;
use App\Service\Support\RecipientResolver;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\DateValue;
use Module\Email\Contract\MailerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class SupportNotificationEmail extends EmailAbstract
{
    public function __construct(
        BlocklistInterface $blocklist,
        MockSampleFactory $samples,
        MailerInterface $mailer,
        private ConfigService $config,
        private RecipientResolver $recipientResolver,
        private LoggerInterface $logger,
        private TranslatorInterface $translator,
        private ContentSanitizer $sanitizer,
    ) {
        parent::__construct($blocklist, $samples, $mailer);
    }

    public function getIdentifier(): string
    {
        return EmailType::SupportNotification->value;
    }

    public function getTriggerLabel(): string
    {
        return 'admin_email_templates.trigger_support_notification';
    }

    public function getDisplayMockData(string $locale): array
    {
        $sample = $this->samples->create($locale);

        return [
            'subject' => sprintf('New Support Request from %s', $sample->recipientName),
            'context' => [
                'audience' => $this->translator->trans(SupportAudience::Organizer->label(), [], null, $locale),
                'name' => $sample->recipientName,
                'email' => 'florence.shaw@example.org',
                'message' => $sample->messageText,
                'createdAt' => $sample->dates->createdAt,
                'lang' => $locale,
            ],
        ];
    }

    public function getGuardRules(): array
    {
        return [
            new SupportRequestPresentRule(),
            new OutboundMailerNotBlocklistedRule($this->blocklist, $this->config),
        ];
    }

    public function compose(array $context): array
    {
        /** @var SupportRequest $request */
        $request = $context['request'];

        $recipients = $this->recipientResolver->resolve($request);
        if ($recipients === []) {
            $this->logger->warning('Support ticket received but no recipients could be resolved', [
                'support_request_id' => $request->getId(),
            ]);
            return [];
        }

        $emails = [];
        foreach ($recipients as $recipient) {
            $email = new TemplatedEmail();
            $email->from($this->config->getMailerAddress());
            $email->to((string) $recipient->getEmail());
            $email->locale($recipient->getLocale());
            $email->context([
                'audience' => $this->translator->trans($request->getAudience()->label(), [], null, $recipient->getLocale()),
                'name' => $request->getRequesterLabel() ?? $this->translator->trans('admin_support.requester_guest', [], null, $recipient->getLocale()),
                'email' => $request->getEmail() ?? '-',
                'message' => $this->sanitizer->toPlainText($request->getMessage()),
                'createdAt' => DateValue::dateTime($request->getCreatedAt()),
            ]);

            $emails[] = $email;
        }

        return $emails;
    }
}
