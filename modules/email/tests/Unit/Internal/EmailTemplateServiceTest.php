<?php declare(strict_types=1);

namespace Module\Email\Tests\Unit\Internal;

use Doctrine\ORM\EntityManagerInterface;
use Module\Email\Contract\DateFormatterInterface;
use Module\Email\Contract\TemplateDefinition;
use Module\Email\Contract\TemplateProviderInterface;
use Module\Email\Internal\DateValues;
use Module\Email\Internal\EmailTemplateService;
use Module\Email\Internal\Entity\EmailTemplate;
use Module\Email\Internal\Entity\EmailTemplateTranslation;
use Module\Email\Internal\Repository\EmailTemplateRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

class EmailTemplateServiceTest extends TestCase
{
    private const string IDENTIFIER = 'digest';

    public function testGetTemplateContentReturnsRequestedLanguage(): void
    {
        // Arrange
        $service = $this->service($this->template('de', 'Betreff', '<de>body'));

        // Act
        $content = $service->getTemplateContent(self::IDENTIFIER, 'de');

        // Assert
        static::assertSame(['subject' => 'Betreff', 'body' => '<de>body'], $content);
    }

    public function testGetTemplateContentFallsBackToEnglishWhenLanguageMissing(): void
    {
        // Arrange
        $service = $this->service($this->template('en', 'Welcome', '<en>body'));

        // Act
        $content = $service->getTemplateContent(self::IDENTIFIER, 'de');

        // Assert
        static::assertSame(['subject' => 'Welcome', 'body' => '<en>body'], $content);
    }

    public function testGetTemplateContentThrowsWhenTemplateMissing(): void
    {
        // Arrange
        $service = $this->service(null);

        // Assert
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Email template "digest" not found');

        // Act
        $service->getTemplateContent(self::IDENTIFIER, 'en');
    }

    public function testGetTemplateContentThrowsWhenNoTranslationsExist(): void
    {
        // Arrange
        $template = new EmailTemplate();
        $template->setIdentifier(self::IDENTIFIER);
        $service = $this->service($template);

        // Assert
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No translation found for email template');

        // Act
        $service->getTemplateContent(self::IDENTIFIER, 'en');
    }

    /**
     * @param array<string, mixed> $context
     */
    #[DataProvider('provideRenderCases')]
    public function testRenderContentSubstitutesScalars(string $template, array $context, string $expected): void
    {
        // Arrange
        $service = $this->service(null);

        // Act
        $rendered = $service->renderContent(self::IDENTIFIER, $template, $context);

        // Assert
        static::assertSame($expected, $rendered);
    }

    public static function provideRenderCases(): iterable
    {
        yield 'string substitution' => ['Hi {{name}}!', ['name' => 'Alice'], 'Hi Alice!'];
        yield 'int substitution' => ['Count: {{n}}', ['n' => 42], 'Count: 42'];
        yield 'bool substitution' => ['Flag: {{flag}}', ['flag' => true], 'Flag: 1'];
        yield 'float substitution' => ['Pi: {{pi}}', ['pi' => 3.14], 'Pi: 3.14'];
        yield 'null becomes empty' => ['Mail: {{email}}', ['email' => null], 'Mail: '];
        yield 'array is skipped' => ['List: {{xs}}', ['xs' => [1, 2, 3]], 'List: {{xs}}'];
        yield 'object is skipped' => ['Obj: {{o}}', ['o' => new stdClass()], 'Obj: {{o}}'];
        yield 'unknown placeholder left as-is' => ['Hi {{x}}', [], 'Hi {{x}}'];
        yield 'placeholder used twice' => ['{{a}} and {{a}}', ['a' => 'foo'], 'foo and foo'];
        yield 'line break kept as br' => ['<p>{{greeting}}</p>', ['greeting' => "The Board\nGame Club"], "<p>The Board<br>\nGame Club</p>"];
        yield 'markup escaped before the break is added' => ['{{greeting}}', ['greeting' => "<b>A</b>\nB"], "&lt;b&gt;A&lt;/b&gt;<br>\nB"];
    }

    public function testRenderContentEscapesMarkupInASubstitutedValue(): void
    {
        // Arrange
        $service = $this->service(null);

        // Act
        $result = $service->renderContent(self::IDENTIFIER, '<p>Hello {{username}}</p>', ['username' => '<a href="https://evil.example">Alice</a>']);

        // Assert
        static::assertSame('<p>Hello &lt;a href=&quot;https://evil.example&quot;&gt;Alice&lt;/a&gt;</p>', $result);
    }

    public function testRenderContentLetsADeclaredHtmlVariableThroughAsMarkup(): void
    {
        // Arrange
        $service = $this->service(null);

        // Act
        $result = $service->renderContent(self::IDENTIFIER, '<div>{{eventsHtml}}</div>', ['eventsHtml' => '<ul><li>A real fragment</li></ul>']);

        // Assert
        static::assertSame('<div><ul><li>A real fragment</li></ul></div>', $result);
    }

    public function testAnHtmlVariableOfOneTemplateIsEscapedInAnother(): void
    {
        // Arrange
        $service = $this->service(null);

        // Act
        $result = $service->renderContent('other', '<div>{{eventsHtml}}</div>', ['eventsHtml' => '<b>x</b>']);

        // Assert
        static::assertSame('<div>&lt;b&gt;x&lt;/b&gt;</div>', $result);
    }

    public function testRenderSubjectLeavesTheValueUnescaped(): void
    {
        // Arrange
        $service = $this->service(null);

        // Act
        $result = $service->renderSubject('Message from {{sender}}', ['sender' => 'Tom & Jerry']);

        // Assert
        static::assertSame('Message from Tom & Jerry', $result);
    }

    public function testGetDefaultTemplatesCarriesEachDefinitionsFields(): void
    {
        // Arrange
        $service = $this->service(null);

        // Act
        $templates = $service->getDefaultTemplates('en');

        // Assert
        static::assertSame(
            [
                self::IDENTIFIER => [
                    'subject' => 'Digest',
                    'body' => '<p>{{eventsHtml}}</p>',
                    'variables' => ['eventsHtml'],
                    'htmlVariables' => ['eventsHtml'],
                ],
                'other' => ['subject' => 'Other', 'body' => '<p>{{eventsHtml}}</p>', 'variables' => ['eventsHtml'], 'htmlVariables' => []],
            ],
            $templates,
        );
    }

    public function testRenderFillsSubjectAndBodyOfTheStoredTranslation(): void
    {
        // Arrange
        $service = $this->service($this->template('en', 'Hi {{name}}', '<p>{{name}}</p>{{eventsHtml}}'));

        // Act
        $rendered = $service->render(self::IDENTIFIER, 'de', ['name' => '<b>Ann</b>', 'eventsHtml' => '<ul></ul>']);

        // Assert
        static::assertSame(['subject' => 'Hi <b>Ann</b>', 'body' => '<p>&lt;b&gt;Ann&lt;/b&gt;</p><ul></ul>'], $rendered);
    }

    public function testSeedCreatesWhatIsMissingInEveryLanguageAndLeavesStoredWordingAlone(): void
    {
        // Arrange
        $stored = $this->template('en', 'Typed by an admin', '<p>admin</p>');
        $service = $this->service(null, $this->repoStoring($stored));

        // Act
        $seeded = $service->seed(['en', 'de']);

        // Assert
        static::assertSame(['templates' => ['other'], 'translations' => ['digest (de)', 'other (en)', 'other (de)'], 'overwritten' => []], $seeded);
        static::assertSame('Typed by an admin', $stored->getSubject('en'));
    }

    public function testSeedWithOverwriteResetsStoredWordingToTheShippedDefault(): void
    {
        // Arrange
        $stored = $this->template('en', 'Typed by an admin', '<p>admin</p>');
        $service = $this->service(null, $this->repoStoring($stored));

        // Act
        $seeded = $service->seed(['en'], overwrite: true);

        // Assert
        static::assertSame(['digest (en)'], $seeded['overwritten']);
        static::assertSame('Digest', $stored->getSubject('en'));
    }

    public function testSeedLanguageAddsTheDefaultOnlyWhereTheTranslationIsMissing(): void
    {
        // Arrange
        $stored = $this->template('en', 'Digest', '<p>stored</p>');
        $repo = $this->createStub(EmailTemplateRepository::class);
        $repo->method('findByIdentifier')->willReturnCallback(static fn(string $identifier): ?EmailTemplate => $identifier === self::IDENTIFIER
            ? $stored
            : null);
        $persisted = [];
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });
        $service = $this->service(null, $repo, $em);

        // Act
        $service->seedLanguage('de');
        $service->seedLanguage('en');

        // Assert
        static::assertCount(1, $persisted);
        static::assertInstanceOf(EmailTemplateTranslation::class, $persisted[0]);
        static::assertSame('de', $persisted[0]->getLanguage());
        static::assertSame('Digest', $persisted[0]->getSubject());
        static::assertSame($stored, $persisted[0]->getEmailTemplate());
    }

    public function testResetToDefaultOverwritesEveryStoredTranslationOfTheTemplate(): void
    {
        // Arrange
        $stored = $this->template('en', 'Edited', '<p>{{contactType}}</p>');
        $repo = $this->createMock(EmailTemplateRepository::class);
        $repo->expects($this->once())->method('findByIdentifier')->with(self::IDENTIFIER)->willReturn($stored);
        $service = $this->service(null, $repo);

        // Act
        $service->resetToDefault(self::IDENTIFIER);

        // Assert
        $translation = $stored->findTranslation('en');
        static::assertSame('Digest', $translation?->getSubject());
        static::assertSame('<p>{{eventsHtml}}</p>', $translation?->getBody());
        static::assertSame(['eventsHtml'], $stored->getAvailableVariables());
    }

    public function testResetToDefaultIgnoresATemplateThatIsNotStored(): void
    {
        // Arrange
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('flush');
        $service = $this->service(null, null, $em);

        // Act
        $service->resetToDefault(self::IDENTIFIER);
    }

    public function testRemoveDeletesTheTemplateWithItsTranslations(): void
    {
        // Arrange
        $stored = $this->template('en', 'Digest', '<p>stored</p>');
        $removed = [];
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('remove')->willReturnCallback(static function (object $entity) use (&$removed): void {
            $removed[] = $entity::class;
        });
        $service = $this->service($stored, null, $em);

        // Act
        $service->remove(self::IDENTIFIER);

        // Assert
        static::assertSame([EmailTemplateTranslation::class, EmailTemplate::class], $removed);
    }

    public function testALaterProviderAddsItsTemplatesToTheEarlierOnes(): void
    {
        // Arrange
        $service = $this->chain($this->providing('welcome', 'Welcome'), $this->providing('receipt', 'Your receipt'));

        // Act
        $templates = $service->getDefaultTemplates('en');

        // Assert
        static::assertSame(['welcome', 'receipt'], array_keys($templates));
        static::assertSame('Your receipt', $templates['receipt']['subject']);
    }

    public function testALaterProviderReplacesATemplateOfTheSameIdentifier(): void
    {
        // Arrange
        $service = $this->chain($this->providing('welcome', 'Welcome'), $this->providing('welcome', 'A warmer welcome'));

        // Act
        $templates = $service->getDefaultTemplates('en');

        // Assert
        static::assertSame('A warmer welcome', $templates['welcome']['subject']);
    }

    public function testEachProviderIsAskedForTheRequestedLanguage(): void
    {
        // Arrange
        $provider = $this->createMock(TemplateProviderInterface::class);
        $provider->expects($this->once())->method('getDefinitions')->with('de')->willReturn([]);

        // Act
        $this->chain($provider)->getDefaultTemplates('de');
    }

    private function service(?EmailTemplate $stored, ?EmailTemplateRepository $repo = null, ?EntityManagerInterface $em = null): EmailTemplateService
    {
        if (!$repo instanceof EmailTemplateRepository) {
            $repo = $this->createStub(EmailTemplateRepository::class);
            $repo->method('findByIdentifier')->willReturn($stored);
        }

        $provider = $this->createStub(TemplateProviderInterface::class);
        $provider
            ->method('getDefinitions')
            ->willReturn([
                new TemplateDefinition(self::IDENTIFIER, 'Digest', '<p>{{eventsHtml}}</p>', ['eventsHtml'], ['eventsHtml']),
                new TemplateDefinition('other', 'Other', '<p>{{eventsHtml}}</p>', ['eventsHtml']),
            ]);

        return new EmailTemplateService(
            $repo,
            $em ?? $this->createStub(EntityManagerInterface::class),
            new DateValues($this->createStub(DateFormatterInterface::class)),
            [$provider],
        );
    }

    private function repoStoring(EmailTemplate $stored): EmailTemplateRepository
    {
        $repo = $this->createStub(EmailTemplateRepository::class);
        $repo->method('findByIdentifier')->willReturnCallback(static fn(string $identifier): ?EmailTemplate => $identifier === self::IDENTIFIER
            ? $stored
            : null);

        return $repo;
    }

    private function chain(TemplateProviderInterface ...$providers): EmailTemplateService
    {
        return new EmailTemplateService(
            $this->createStub(EmailTemplateRepository::class),
            $this->createStub(EntityManagerInterface::class),
            new DateValues($this->createStub(DateFormatterInterface::class)),
            $providers,
        );
    }

    private function providing(string $identifier, string $subject): TemplateProviderInterface
    {
        $provider = $this->createStub(TemplateProviderInterface::class);
        $provider->method('getDefinitions')->willReturn([new TemplateDefinition($identifier, $subject, '<p>body</p>', ['amount'])]);

        return $provider;
    }

    private function template(string $language, string $subject, string $body): EmailTemplate
    {
        $translation = new EmailTemplateTranslation();
        $translation->setLanguage($language);
        $translation->setSubject($subject);
        $translation->setBody($body);

        $template = new EmailTemplate();
        $template->setIdentifier(self::IDENTIFIER);
        $template->addTranslation($translation);

        return $template;
    }
}
