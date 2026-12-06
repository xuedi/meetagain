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
        'en' => [Invitation::IDENTIFIER => 'Link your membership of {{association}} to your account'],
        'de' => [Invitation::IDENTIFIER => 'Verknüpfe deine Mitgliedschaft bei {{association}} mit deinem Konto'],
        'zh' => [Invitation::IDENTIFIER => '将你在 {{association}} 的会员身份关联到你的账户'],
        'fr' => [Invitation::IDENTIFIER => 'Relie ton adhésion à {{association}} à ton compte'],
        'es' => [Invitation::IDENTIFIER => 'Vincula tu membresía de {{association}} con tu cuenta'],
        'pt' => [Invitation::IDENTIFIER => 'Liga a tua inscrição de sócio de {{association}} à tua conta'],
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
