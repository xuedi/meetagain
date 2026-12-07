<?php declare(strict_types=1);

namespace Plugin\Association\Emails;

use App\Emails\EmailAbstract;
use App\Emails\Guard\Rule\OutboundMailerNotBlocklistedRule;
use App\Emails\MockSampleFactory;
use App\Service\Config\ConfigService;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\DateValue;
use Module\Email\Contract\MailerInterface;
use Override;
use Plugin\Association\Entity\Motion;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Contracts\Translation\TranslatorInterface;

abstract readonly class AbstractMotion extends EmailAbstract
{
    public const array VARIABLES = ['name', 'association', 'number', 'title', 'receivedAt', 'detail', 'host', 'lang', 'greeting'];

    private const string FALLBACK_LOCALE = 'en';

    public function __construct(
        BlocklistInterface $blocklist,
        MockSampleFactory $samples,
        MailerInterface $mailer,
        private ConfigService $config,
        protected TranslatorInterface $translator,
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
                'number' => '7',
                'title' => $sample->eventTitle,
                'receivedAt' => $sample->dates->createdAt,
                'detail' => $this->translator->trans($this->mockDetailKey(), ['%assembly%' => $sample->eventTitle], null, $locale),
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
        /** @var Motion $motion */
        $motion = $context['motion'];
        $member = $motion->getMember();
        $address = trim((string) $member->getEmail());
        if ($address === '' || $this->blocklist->isBlocked($address)) {
            return [];
        }

        $locale = $this->locale($motion);
        $email = new TemplatedEmail();
        $email->from($this->config->getMailerAddress());
        $email->to($address);
        $email->locale($locale);
        $email->context([
            'name' => $member->getFirstName(),
            'association' => $motion->getOrganization()->getName(),
            'number' => (string) $motion->getNumber(),
            'title' => $motion->getTitle(),
            'receivedAt' => DateValue::dateTime($motion->getReceivedAt()),
            'detail' => $this->detail($motion, $context, $locale),
            'lang' => $locale,
        ]);

        return [$email];
    }

    /**
     * @param array<string, mixed> $context
     */
    abstract protected function detail(Motion $motion, array $context, string $locale): string;

    abstract protected function mockDetailKey(): string;

    private function locale(Motion $motion): string
    {
        $account = $motion->getMember()->getUser();
        if ($account !== null) {
            return $account->getLocale();
        }

        return $motion->getAssembly()?->getLocale() ?? self::FALLBACK_LOCALE;
    }
}
