<?php declare(strict_types=1);

namespace Plugin\Association\Emails;

use App\Emails\EmailAbstract;
use App\Emails\Guard\Rule\OutboundMailerNotBlocklistedRule;
use App\Emails\MockSampleFactory;
use App\Service\Config\ConfigService;
use DateTimeImmutable;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\MailerInterface;
use Override;
use Plugin\Association\Entity\Delivery;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;

readonly class AssemblyInvitation extends EmailAbstract
{
    public const string IDENTIFIER = 'association_assembly_invitation';
    public const array VARIABLES = ['name', 'association', 'title', 'document', 'host', 'lang', 'greeting'];
    public const array HTML_VARIABLES = ['document'];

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
        return 'association_email.trigger_assembly_invitation';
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
                'document' => '<p>' . htmlspecialchars($sample->eventTitle) . '</p>',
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
    public function getMaxSendBy(array $context, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $delivery = $context['delivery'] ?? null;

        return $delivery instanceof Delivery ? $delivery->getAssembly()->getConvocation()?->getMeetingStartsAt() : null;
    }

    #[Override]
    public function compose(array $context): array
    {
        /** @var Delivery $delivery */
        $delivery = $context['delivery'];
        $assembly = $delivery->getAssembly();
        $convocation = $assembly->getConvocation();
        $address = trim((string) $delivery->getAddress());
        if ($convocation === null || $address === '' || $this->blocklist->isBlocked($address)) {
            return [];
        }

        $email = new TemplatedEmail();
        $email->from($this->config->getMailerAddress());
        $email->to($address);
        $email->locale($convocation->getLocale());
        $email->context([
            'name' => $delivery->getMember()->getFirstName(),
            'association' => $assembly->getOrganization()->getName(),
            'title' => $assembly->getTitle(),
            'document' => $convocation->getBody(),
            'lang' => $convocation->getLocale(),
        ]);

        return [$email];
    }
}
