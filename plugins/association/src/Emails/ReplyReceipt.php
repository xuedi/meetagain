<?php declare(strict_types=1);

namespace Plugin\Association\Emails;

use App\Emails\EmailAbstract;
use App\Emails\Guard\Rule\OutboundMailerNotBlocklistedRule;
use App\Emails\MockSampleFactory;
use App\Service\Config\ConfigService;
use DateTimeImmutable;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\DateValue;
use Module\Email\Contract\MailerInterface;
use Override;
use Plugin\Association\Entity\Member;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;

readonly class ReplyReceipt extends EmailAbstract
{
    public const string IDENTIFIER = 'association_reply_receipt';
    public const array VARIABLES = ['name', 'association', 'title', 'statement', 'declaredAt', 'host', 'lang', 'greeting'];

    public function __construct(
        BlocklistInterface $blocklist,
        MockSampleFactory $samples,
        MailerInterface $mailer,
        private ConfigService $config,
    ) {
        parent::__construct($blocklist, $samples, $mailer);
    }

    #[Override]
    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    #[Override]
    public function getTriggerLabel(): string
    {
        return 'association_email.trigger_reply_receipt';
    }

    #[Override]
    public function getDisplayMockData(string $locale): array
    {
        $sample = $this->samples->create($locale);

        return [
            'subject' => TemplateProvider::SUBJECTS['en'][self::IDENTIFIER],
            'context' => [
                'name' => $sample->recipientName,
                'association' => $sample->originName,
                'title' => $sample->eventTitle,
                'statement' => $sample->eventTitle,
                'declaredAt' => $sample->eventDate,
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
        /** @var Member $member */
        $member = $context['member'];
        /** @var DateTimeImmutable $declaredAt */
        $declaredAt = $context['declaredAt'];
        $address = trim((string) $member->getEmail());
        if ($address === '' || $this->blocklist->isBlocked($address)) {
            return [];
        }
        $locale = (string) $context['locale'];

        $email = new TemplatedEmail();
        $email->from($this->config->getMailerAddress());
        $email->to($address);
        $email->locale($locale);
        $email->context([
            'name' => $member->getFirstName(),
            'association' => $member->getOrganization()->getName(),
            'title' => (string) $context['title'],
            'statement' => (string) $context['statement'],
            'declaredAt' => DateValue::dateTime($declaredAt),
            'lang' => $locale,
        ]);

        return [$email];
    }
}
