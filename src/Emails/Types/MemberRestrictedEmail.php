<?php declare(strict_types=1);

namespace App\Emails\Types;

use App\Emails\EmailAbstract;
use App\Emails\Guard\Rule\OutboundMailerNotBlocklistedRule;
use App\Emails\MockSampleFactory;
use App\Entity\User;
use App\Enum\EmailType;
use App\Service\Config\ConfigService;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\MailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;

readonly class MemberRestrictedEmail extends EmailAbstract
{
    public function __construct(
        BlocklistInterface $blocklist,
        MockSampleFactory $samples,
        MailerInterface $mailer,
        private ConfigService $config,
    ) {
        parent::__construct($blocklist, $samples, $mailer);
    }

    public function getIdentifier(): string
    {
        return EmailType::MemberRestricted->value;
    }

    public function getTriggerLabel(): string
    {
        return 'admin_email_templates.trigger_member_restricted';
    }

    public function getDisplayMockData(string $locale): array
    {
        $sample = $this->samples->create($locale);

        return [
            'subject' => 'You can read, but not post',
            'context' => [
                'name' => $sample->recipientName,
                'reason' => $sample->responseText,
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
        $user = $context['user'] ?? null;
        if (!$user instanceof User) {
            return [];
        }

        $locale = $user->getLocale();

        $email = new TemplatedEmail();
        $email->from($this->config->getMailerAddress());
        $email->to((string) $user->getEmail());
        $replyAddress = $this->config->getReplyAddress();
        if ($replyAddress !== null) {
            $email->replyTo($replyAddress);
        }
        $email->locale($locale);
        $email->context([
            'name' => $user->getName(),
            'reason' => (string) $context['reason'],
            'lang' => $locale,
        ]);

        return [$email];
    }
}
