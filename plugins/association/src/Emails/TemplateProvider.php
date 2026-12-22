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
            DuesNotice::IDENTIFIER => 'Dues notice - {{association}}',
            PreNotification::IDENTIFIER => 'Direct debit on {{dueOn}} - {{association}}',
            Reminder::IDENTIFIER => 'Payment reminder - {{association}}',
            MandateCopy::IDENTIFIER => 'Your SEPA direct debit mandate - {{association}}',
            ReceiptReady::IDENTIFIER => 'Your donation receipt no. {{number}} - {{association}}',
            DeclarationRequest::IDENTIFIER => 'Please sign your declaration for {{year}} - {{association}}',
            DeclarationCopy::IDENTIFIER => 'Your declaration for {{year}} - {{association}}',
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
            DuesNotice::IDENTIFIER => 'Beitragsrechnung - {{association}}',
            PreNotification::IDENTIFIER => 'Lastschrift zum {{dueOn}} - {{association}}',
            Reminder::IDENTIFIER => 'Zahlungserinnerung - {{association}}',
            MandateCopy::IDENTIFIER => 'Dein SEPA-Lastschriftmandat - {{association}}',
            ReceiptReady::IDENTIFIER => 'Deine Zuwendungsbestätigung Nr. {{number}} - {{association}}',
            DeclarationRequest::IDENTIFIER => 'Bitte unterschreibe deine Erklärung für {{year}} - {{association}}',
            DeclarationCopy::IDENTIFIER => 'Deine Erklärung für {{year}} - {{association}}',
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
            DuesNotice::IDENTIFIER => '会费通知 - {{association}}',
            PreNotification::IDENTIFIER => '{{dueOn}} 的直接扣款 - {{association}}',
            Reminder::IDENTIFIER => '付款提醒 - {{association}}',
            MandateCopy::IDENTIFIER => '你的 SEPA 直接扣款授权 - {{association}}',
            ReceiptReady::IDENTIFIER => '你的第 {{number}} 号捐赠收据 - {{association}}',
            DeclarationRequest::IDENTIFIER => '请签署你的 {{year}} 年度声明 - {{association}}',
            DeclarationCopy::IDENTIFIER => '你的 {{year}} 年度声明 - {{association}}',
        ],
        'zt' => [
            Invitation::IDENTIFIER => '將你在 {{association}} 的會員身分連結到你的帳號',
            AssemblyInvitation::IDENTIFIER => '邀請：{{title}} - {{association}}',
            AssemblyCancellation::IDENTIFIER => '已取消：{{title}} - {{association}}',
            MotionReceived::IDENTIFIER => '已收到第 {{number}} 號提案 - {{association}}',
            MotionAdmitted::IDENTIFIER => '第 {{number}} 號提案已受理 - {{association}}',
            MotionRefused::IDENTIFIER => '第 {{number}} 號提案未獲受理 - {{association}}',
            CircularRequest::IDENTIFIER => '請回覆：{{title}} - {{association}}',
            ReplyReceipt::IDENTIFIER => '已收到你的回覆 - {{association}}',
            DuesNotice::IDENTIFIER => '會費通知 - {{association}}',
            PreNotification::IDENTIFIER => '{{dueOn}} 的自動扣款 - {{association}}',
            Reminder::IDENTIFIER => '付款提醒 - {{association}}',
            MandateCopy::IDENTIFIER => '你的 SEPA 自動扣款授權 - {{association}}',
            ReceiptReady::IDENTIFIER => '你的第 {{number}} 號捐款收據 - {{association}}',
            DeclarationRequest::IDENTIFIER => '請簽署你的 {{year}} 年度聲明 - {{association}}',
            DeclarationCopy::IDENTIFIER => '你的 {{year}} 年度聲明 - {{association}}',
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
            DuesNotice::IDENTIFIER => 'Avis de cotisation - {{association}}',
            PreNotification::IDENTIFIER => 'Prélèvement le {{dueOn}} - {{association}}',
            Reminder::IDENTIFIER => 'Rappel de paiement - {{association}}',
            MandateCopy::IDENTIFIER => 'Ton mandat de prélèvement SEPA - {{association}}',
            ReceiptReady::IDENTIFIER => 'Ton reçu de don n° {{number}} - {{association}}',
            DeclarationRequest::IDENTIFIER => 'Merci de signer ta déclaration pour {{year}} - {{association}}',
            DeclarationCopy::IDENTIFIER => 'Ta déclaration pour {{year}} - {{association}}',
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
            DuesNotice::IDENTIFIER => 'Aviso de cuota - {{association}}',
            PreNotification::IDENTIFIER => 'Adeudo directo el {{dueOn}} - {{association}}',
            Reminder::IDENTIFIER => 'Recordatorio de pago - {{association}}',
            MandateCopy::IDENTIFIER => 'Tu orden de domiciliación SEPA - {{association}}',
            ReceiptReady::IDENTIFIER => 'Tu recibo de donación n.º {{number}} - {{association}}',
            DeclarationRequest::IDENTIFIER => 'Firma tu declaración de {{year}}, por favor - {{association}}',
            DeclarationCopy::IDENTIFIER => 'Tu declaración de {{year}} - {{association}}',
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
            DuesNotice::IDENTIFIER => 'Aviso de quota - {{association}}',
            PreNotification::IDENTIFIER => 'Débito direto em {{dueOn}} - {{association}}',
            Reminder::IDENTIFIER => 'Lembrete de pagamento - {{association}}',
            MandateCopy::IDENTIFIER => 'A tua autorização de débito direto SEPA - {{association}}',
            ReceiptReady::IDENTIFIER => 'O teu recibo de donativo n.º {{number}} - {{association}}',
            DeclarationRequest::IDENTIFIER => 'Assina a tua declaração de {{year}}, por favor - {{association}}',
            DeclarationCopy::IDENTIFIER => 'A tua declaração de {{year}} - {{association}}',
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
        foreach ([DuesNotice::class, PreNotification::class, Reminder::class] as $class) {
            $definitions[] = new TemplateDefinition(
                identifier: $class::IDENTIFIER,
                subject: $subjects[$class::IDENTIFIER],
                body: $this->loadBody($class::IDENTIFIER, $language),
                variables: $class::VARIABLES,
                htmlVariables: $class::HTML_VARIABLES,
            );
        }
        foreach ([MandateCopy::class, ReceiptReady::class, DeclarationRequest::class, DeclarationCopy::class] as $class) {
            $definitions[] = new TemplateDefinition(
                identifier: $class::IDENTIFIER,
                subject: $subjects[$class::IDENTIFIER],
                body: $this->loadBody($class::IDENTIFIER, $language),
                variables: $class::VARIABLES,
            );
        }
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
