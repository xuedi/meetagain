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

readonly class Invitation extends EmailAbstract
{
    public const string IDENTIFIER = 'association_invitation';
    public const array VARIABLES = ['name', 'association', 'token', 'expires', 'host', 'lang', 'greeting'];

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
        return 'association_email.trigger_invitation';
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
                'token' => str_repeat('0', 64),
                'expires' => $sample->dates->expiresAt,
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
        /** @var DateTimeImmutable $expiresAt */
        $expiresAt = $context['expiresAt'];
        $locale = (string) $context['locale'];
        $address = trim((string) $member->getEmail());
        if ($address === '' || $this->blocklist->isBlocked($address)) {
            return [];
        }

        $email = new TemplatedEmail();
        $email->from($this->config->getMailerAddress());
        $email->to($address);
        $email->locale($locale);
        $email->context([
            'name' => $member->getFirstName(),
            'association' => $member->getOrganization()->getName(),
            'token' => (string) $context['token'],
            'expires' => DateValue::date($expiresAt),
            'lang' => $locale,
        ]);

        return [$email];
    }
}
