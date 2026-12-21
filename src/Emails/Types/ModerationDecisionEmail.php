<?php declare(strict_types=1);

namespace App\Emails\Types;

use App\Emails\EmailAbstract;
use App\Emails\Guard\Rule\OutboundMailerNotBlocklistedRule;
use App\Emails\MockSampleFactory;
use App\Entity\ModerationReport;
use App\Entity\User;
use App\Enum\EmailType;
use App\Enum\ModerationReportStatus;
use App\Service\Config\ConfigService;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\MailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class ModerationDecisionEmail extends EmailAbstract
{
    private const string DECISION_ACTIONED = 'moderation_mail.decision_actioned';
    private const string DECISION_DISMISSED = 'moderation_mail.decision_dismissed';

    public function __construct(
        BlocklistInterface $blocklist,
        MockSampleFactory $samples,
        MailerInterface $mailer,
        private ConfigService $config,
        private TranslatorInterface $translator,
    ) {
        parent::__construct($blocklist, $samples, $mailer);
    }

    public function getIdentifier(): string
    {
        return EmailType::ModerationDecision->value;
    }

    public function getTriggerLabel(): string
    {
        return 'admin_email_templates.trigger_moderation_decision';
    }

    public function getDisplayMockData(string $locale): array
    {
        $sample = $this->samples->create($locale);

        return [
            'subject' => 'A decision on your report',
            'context' => [
                'name' => $sample->recipientName,
                'decision' => $this->translator->trans(self::DECISION_ACTIONED, [], null, $locale),
                'reportId' => 42,
                'host' => $sample->host,
                'url' => $sample->url,
                'lang' => $locale,
            ],
        ];
    }

    public function getGuardRules(): array
    {
        return [
            new OutboundMailerNotBlocklistedRule($this->blocklist, $this->config),
        ];
    }

    public function compose(array $context): array
    {
        /** @var ModerationReport $report */
        $report = $context['report'];
        $reporter = $report->getReporter();
        if (!$reporter instanceof User) {
            return [];
        }

        $locale = $reporter->getLocale();
        $decisionKey = $report->getStatus() === ModerationReportStatus::Actioned ? self::DECISION_ACTIONED : self::DECISION_DISMISSED;

        $email = new TemplatedEmail();
        $email->from($this->config->getMailerAddress());
        $email->to((string) $reporter->getEmail());
        $replyAddress = $this->config->getReplyAddress();
        if ($replyAddress !== null) {
            $email->replyTo($replyAddress);
        }
        $email->locale($locale);
        $email->context([
            'name' => $reporter->getName(),
            'decision' => $this->translator->trans($decisionKey, [], null, $locale),
            'reportId' => $report->getId(),
            'lang' => $locale,
        ]);

        return [$email];
    }
}
