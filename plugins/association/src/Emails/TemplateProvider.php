<?php declare(strict_types=1);

namespace Plugin\Association\Emails;

use App\ExtendedFilesystem;
use Module\Email\Contract\TemplateDefinition;
use Module\Email\Contract\TemplateProviderInterface;
use Override;
use RuntimeException;

readonly class TemplateProvider implements TemplateProviderInterface
{
    private const string TEMPLATE_PATH = __DIR__ . '/../../templates/email/defaults/';
    private const string FALLBACK_LANGUAGE = 'en';

    /** @var array<string, array<string, string>> */
    public const array SUBJECTS = [
        'en' => [
            Invitation::IDENTIFIER => 'Link your membership of {{association}} to your account',
            AssemblyInvitation::IDENTIFIER => 'Invitation: {{title}} - {{association}}',
            AssemblyCancellation::IDENTIFIER => 'Cancelled: {{title}} - {{association}}',
            MotionReceived::IDENTIFIER => 'Motion no. {{number}} received - {{association}}',
            MotionAdmitted::IDENTIFIER => 'Motion no. {{number}} admitted - {{association}}',
            MotionRefused::IDENTIFIER => 'Motion no. {{number}} not admitted - {{association}}',
            CircularRequest::IDENTIFIER => 'Please reply: {{title}} - {{association}}',
            ReplyReceipt::IDENTIFIER => 'Your reply has been received - {{association}}',
        ],
        'de' => [
            Invitation::IDENTIFIER => 'Verknüpfe deine Mitgliedschaft bei {{association}} mit deinem Konto',
            AssemblyInvitation::IDENTIFIER => 'Einladung: {{title}} - {{association}}',
            AssemblyCancellation::IDENTIFIER => 'Abgesagt: {{title}} - {{association}}',
            MotionReceived::IDENTIFIER => 'Antrag Nr. {{number}} eingegangen - {{association}}',
            MotionAdmitted::IDENTIFIER => 'Antrag Nr. {{number}} zugelassen - {{association}}',
            MotionRefused::IDENTIFIER => 'Antrag Nr. {{number}} nicht zugelassen - {{association}}',
            CircularRequest::IDENTIFIER => 'Bitte antworten: {{title}} - {{association}}',
            ReplyReceipt::IDENTIFIER => 'Deine Erklärung ist eingegangen - {{association}}',
        ],
        'zh' => [
            Invitation::IDENTIFIER => '将你在 {{association}} 的会员身份关联到你的账户',
            AssemblyInvitation::IDENTIFIER => '邀请：{{title}} - {{association}}',
            AssemblyCancellation::IDENTIFIER => '已取消：{{title}} - {{association}}',
            MotionReceived::IDENTIFIER => '已收到第 {{number}} 号动议 - {{association}}',
            MotionAdmitted::IDENTIFIER => '第 {{number}} 号动议已受理 - {{association}}',
            MotionRefused::IDENTIFIER => '第 {{number}} 号动议未获受理 - {{association}}',
            CircularRequest::IDENTIFIER => '请回复：{{title}} - {{association}}',
            ReplyReceipt::IDENTIFIER => '已收到你的回复 - {{association}}',
        ],
        'fr' => [
            Invitation::IDENTIFIER => 'Relie ton adhésion à {{association}} à ton compte',
            AssemblyInvitation::IDENTIFIER => 'Convocation : {{title}} - {{association}}',
            AssemblyCancellation::IDENTIFIER => 'Annulée : {{title}} - {{association}}',
            MotionReceived::IDENTIFIER => 'Motion n° {{number}} reçue - {{association}}',
            MotionAdmitted::IDENTIFIER => 'Motion n° {{number}} admise - {{association}}',
            MotionRefused::IDENTIFIER => 'Motion n° {{number}} non admise - {{association}}',
            CircularRequest::IDENTIFIER => 'Merci de répondre : {{title}} - {{association}}',
            ReplyReceipt::IDENTIFIER => 'Ta réponse a été reçue - {{association}}',
        ],
        'es' => [
            Invitation::IDENTIFIER => 'Vincula tu membresía de {{association}} con tu cuenta',
            AssemblyInvitation::IDENTIFIER => 'Convocatoria: {{title}} - {{association}}',
            AssemblyCancellation::IDENTIFIER => 'Cancelada: {{title}} - {{association}}',
            MotionReceived::IDENTIFIER => 'Moción n.º {{number}} recibida - {{association}}',
            MotionAdmitted::IDENTIFIER => 'Moción n.º {{number}} admitida - {{association}}',
            MotionRefused::IDENTIFIER => 'Moción n.º {{number}} no admitida - {{association}}',
            CircularRequest::IDENTIFIER => 'Responde, por favor: {{title}} - {{association}}',
            ReplyReceipt::IDENTIFIER => 'Hemos recibido tu respuesta - {{association}}',
        ],
        'pt' => [
            Invitation::IDENTIFIER => 'Liga a tua inscrição de sócio de {{association}} à tua conta',
            AssemblyInvitation::IDENTIFIER => 'Convocatória: {{title}} - {{association}}',
            AssemblyCancellation::IDENTIFIER => 'Cancelada: {{title}} - {{association}}',
            MotionReceived::IDENTIFIER => 'Proposta n.º {{number}} recebida - {{association}}',
            MotionAdmitted::IDENTIFIER => 'Proposta n.º {{number}} admitida - {{association}}',
            MotionRefused::IDENTIFIER => 'Proposta n.º {{number}} não admitida - {{association}}',
            CircularRequest::IDENTIFIER => 'Por favor responde: {{title}} - {{association}}',
            ReplyReceipt::IDENTIFIER => 'A tua resposta foi recebida - {{association}}',
        ],
    ];

    public function __construct(
        private ExtendedFilesystem $fs,
    ) {}

    #[Override]
    public function getDefinitions(string $language): array
    {
        $subjects = self::SUBJECTS[$language] ?? self::SUBJECTS[self::FALLBACK_LANGUAGE];

        $definitions = [
            new TemplateDefinition(
                identifier: Invitation::IDENTIFIER,
                subject: $subjects[Invitation::IDENTIFIER],
                body: $this->loadBody(Invitation::IDENTIFIER, $language),
                variables: Invitation::VARIABLES,
            ),
            new TemplateDefinition(
                identifier: AssemblyInvitation::IDENTIFIER,
                subject: $subjects[AssemblyInvitation::IDENTIFIER],
                body: $this->loadBody(AssemblyInvitation::IDENTIFIER, $language),
                variables: AssemblyInvitation::VARIABLES,
                htmlVariables: AssemblyInvitation::HTML_VARIABLES,
            ),
            new TemplateDefinition(
                identifier: AssemblyCancellation::IDENTIFIER,
                subject: $subjects[AssemblyCancellation::IDENTIFIER],
                body: $this->loadBody(AssemblyCancellation::IDENTIFIER, $language),
                variables: AssemblyCancellation::VARIABLES,
            ),
        ];
        $definitions[] = new TemplateDefinition(
            identifier: CircularRequest::IDENTIFIER,
            subject: $subjects[CircularRequest::IDENTIFIER],
            body: $this->loadBody(CircularRequest::IDENTIFIER, $language),
            variables: CircularRequest::VARIABLES,
            htmlVariables: CircularRequest::HTML_VARIABLES,
        );
        $definitions[] = new TemplateDefinition(
            identifier: ReplyReceipt::IDENTIFIER,
            subject: $subjects[ReplyReceipt::IDENTIFIER],
            body: $this->loadBody(ReplyReceipt::IDENTIFIER, $language),
            variables: ReplyReceipt::VARIABLES,
        );
        foreach ([MotionReceived::IDENTIFIER, MotionAdmitted::IDENTIFIER, MotionRefused::IDENTIFIER] as $identifier) {
            $definitions[] = new TemplateDefinition(
                identifier: $identifier,
                subject: $subjects[$identifier],
                body: $this->loadBody($identifier, $language),
                variables: AbstractMotion::VARIABLES,
            );
        }

        return $definitions;
    }

    private function loadBody(string $identifier, string $language): string
    {
        foreach ([$language, self::FALLBACK_LANGUAGE] as $candidate) {
            $path = self::TEMPLATE_PATH . $candidate . '/' . $identifier . '.html';
            if ($this->fs->fileExists($path)) {
                return $this->fs->getFileContents($path) ?: '';
            }
        }

        throw new RuntimeException(sprintf('Email template file not found for "%s".', $identifier));
    }
}
