<?php declare(strict_types=1);

namespace App\Emails\Types;

use App\Emails\EmailAbstract;
use App\Emails\Guard\Rule\OutboundMailerNotBlocklistedRule;
use App\Emails\MockSampleFactory;
use App\Entity\User;
use App\Enum\EmailType;
use App\Enum\ModerationReportReason;
use App\Service\Config\ConfigService;
use DateTimeImmutable;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\DateText;
use Module\Email\Contract\DateValue;
use Module\Email\Contract\MailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class ModerationActionEmail extends EmailAbstract
{
    public const string MEASURE_REMOVED = 'moderation_mail.measure_removed';
    public const string MEASURE_SUSPENDED = 'moderation_mail.measure_suspended';
    public const string MEASURE_BLOCKED = 'moderation_mail.measure_blocked';
    public const string MEASURE_ITEM_REMOVED = 'moderation_mail.measure_item_removed';
    public const string FACTS_ITEM_REMOVED = 'moderation_mail.facts_item_removed';

    private const string UNTIL_PLACEHOLDER = 'MA_UNTIL';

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
        return EmailType::ModerationAction->value;
    }

    public function getTriggerLabel(): string
    {
        return 'admin_email_templates.trigger_moderation_action';
    }

    public function getDisplayMockData(string $locale): array
    {
        $sample = $this->samples->create($locale);

        return [
            'subject' => 'A decision of the moderators',
            'context' => [
                'name' => $sample->recipientName,
                'measure' => $this->translator->trans(self::MEASURE_REMOVED, [], null, $locale),
                'reason' => $this->translator->trans(ModerationReportReason::Harassment->label(), [], null, $locale),
                'facts' => $sample->responseText,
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
        $recipient = $context['recipient'] ?? null;
        if (!$recipient instanceof User) {
            return [];
        }

        $locale = $recipient->getLocale();
        $params = is_array($context['measureParams'] ?? null) ? $context['measureParams'] : [];
        $until = $context['until'] ?? null;
        $note = $context['note'] ?? null;
        $factsKey = (string) ($context['factsKey'] ?? '');
        $facts = is_string($note) && $note !== '' ? $note : $this->translator->trans($factsKey, [], null, $locale);

        $email = new TemplatedEmail();
        $email->from($this->config->getMailerAddress());
        $email->to((string) $recipient->getEmail());
        $replyAddress = $this->config->getReplyAddress();
        if ($replyAddress !== null) {
            $email->replyTo($replyAddress);
        }
        $email->locale($locale);
        $email->context([
            'name' => $recipient->getName(),
            'measure' => $this->measure((string) $context['measure'], $params, $until, $locale),
            'reason' => $this->reasons($context['reasons'] ?? [], $locale),
            'facts' => $facts,
            'lang' => $locale,
        ]);

        return [$email];
    }

    private function reasons(mixed $keys, string $locale): string
    {
        $labels = [];
        foreach (is_array($keys) ? $keys : [] as $key) {
            $labels[] = $this->translator->trans((string) $key, [], null, $locale);
        }

        return implode(', ', array_unique($labels));
    }

    /** @param array<string, string> $params */
    private function measure(string $key, array $params, mixed $until, string $locale): string|DateText
    {
        if (!$until instanceof DateTimeImmutable) {
            return $this->translator->trans($key, $params, null, $locale);
        }

        $text = $this->translator->trans($key, [...$params, '%until%' => self::UNTIL_PLACEHOLDER], null, $locale);

        return new DateText($text, [self::UNTIL_PLACEHOLDER => DateValue::dateTime($until)]);
    }
}
