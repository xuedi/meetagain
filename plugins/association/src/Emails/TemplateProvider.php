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
        ],
        'de' => [
            Invitation::IDENTIFIER => 'Verknüpfe deine Mitgliedschaft bei {{association}} mit deinem Konto',
            AssemblyInvitation::IDENTIFIER => 'Einladung: {{title}} - {{association}}',
            AssemblyCancellation::IDENTIFIER => 'Abgesagt: {{title}} - {{association}}',
        ],
        'zh' => [
            Invitation::IDENTIFIER => '将你在 {{association}} 的会员身份关联到你的账户',
            AssemblyInvitation::IDENTIFIER => '邀请：{{title}} - {{association}}',
            AssemblyCancellation::IDENTIFIER => '已取消：{{title}} - {{association}}',
        ],
        'fr' => [
            Invitation::IDENTIFIER => 'Relie ton adhésion à {{association}} à ton compte',
            AssemblyInvitation::IDENTIFIER => 'Convocation : {{title}} - {{association}}',
            AssemblyCancellation::IDENTIFIER => 'Annulée : {{title}} - {{association}}',
        ],
        'es' => [
            Invitation::IDENTIFIER => 'Vincula tu membresía de {{association}} con tu cuenta',
            AssemblyInvitation::IDENTIFIER => 'Convocatoria: {{title}} - {{association}}',
            AssemblyCancellation::IDENTIFIER => 'Cancelada: {{title}} - {{association}}',
        ],
        'pt' => [
            Invitation::IDENTIFIER => 'Liga a tua inscrição de sócio de {{association}} à tua conta',
            AssemblyInvitation::IDENTIFIER => 'Convocatória: {{title}} - {{association}}',
            AssemblyCancellation::IDENTIFIER => 'Cancelada: {{title}} - {{association}}',
        ],
    ];

    public function __construct(
        private ExtendedFilesystem $fs,
    ) {}

    #[Override]
    public function getDefinitions(string $language): array
    {
        $subjects = self::SUBJECTS[$language] ?? self::SUBJECTS[self::FALLBACK_LANGUAGE];

        return [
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
