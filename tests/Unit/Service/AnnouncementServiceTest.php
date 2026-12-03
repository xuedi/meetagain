<?php declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Emails\Types\AnnouncementEmail;
use App\Entity\Announcement;
use App\Entity\Cms;
use App\Entity\CmsBlock;
use App\Entity\Image;
use App\Entity\NotificationSettings;
use App\Entity\User;
use App\Enum\AnnouncementStatus;
use App\Enum\CmsBlock\CmsBlockType;
use App\Enum\EmailType;
use App\Filter\Email\AudienceFilterService;
use App\Repository\AnnouncementRepository;
use App\Repository\ImageRepository;
use App\Repository\UserRepository;
use App\Service\Cms\AnnouncementService;
use App\Service\Config\ConfigService;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Module\Email\Contract\TemplatesInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class AnnouncementServiceTest extends TestCase
{
    public function testSendThrowsExceptionWhenNotDraft(): void
    {
        // Arrange
        $announcement = $this->createStub(Announcement::class);
        $announcement->method('isDraft')->willReturn(false);

        $subject = new AnnouncementService(
            em: $this->createStub(EntityManagerInterface::class),
            userRepo: $this->createStub(UserRepository::class),
            configService: $this->createStub(ConfigService::class),
            templates: $this->createStub(TemplatesInterface::class),
            announcementEmail: $this->createStub(AnnouncementEmail::class),
            audience: new AudienceFilterService([]),
            announcementRepo: $this->createStub(AnnouncementRepository::class),
            imageRepo: $this->createStub(ImageRepository::class),
        );

        // Assert
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Announcement has already been sent');

        // Act
        $subject->send($announcement);
    }

    public function testSendThrowsExceptionWhenNoCmsPage(): void
    {
        // Arrange
        $announcement = $this->createStub(Announcement::class);
        $announcement->method('isDraft')->willReturn(true);
        $announcement->method('getCmsPage')->willReturn(null);

        $subject = new AnnouncementService(
            em: $this->createStub(EntityManagerInterface::class),
            userRepo: $this->createStub(UserRepository::class),
            configService: $this->createStub(ConfigService::class),
            templates: $this->createStub(TemplatesInterface::class),
            announcementEmail: $this->createStub(AnnouncementEmail::class),
            audience: new AudienceFilterService([]),
            announcementRepo: $this->createStub(AnnouncementRepository::class),
            imageRepo: $this->createStub(ImageRepository::class),
        );

        // Assert
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Announcement must have a CMS page linked before sending');

        // Act
        $subject->send($announcement);
    }

    public function testSendSuccessfullyProcessesSubscribers(): void
    {
        // Arrange
        $textBlock = $this->createStub(CmsBlock::class);
        $textBlock->method('getLanguage')->willReturn('en');
        $textBlock->method('getType')->willReturn(CmsBlockType::Text);
        $textBlock->method('getJson')->willReturn(['content' => 'Test content']);
        $textBlock->method('getImage')->willReturn(null);

        // Arrange
        $cmsPage = $this->createStub(Cms::class);
        $cmsPage->method('getPageTitle')->willReturn('Test Title');
        $cmsPage->method('getBlocks')->willReturn(new ArrayCollection([$textBlock]));

        // Arrange
        $announcement = $this->createMock(Announcement::class);
        $announcement->method('isDraft')->willReturn(true);
        $announcement->method('getCmsPage')->willReturn($cmsPage);
        $announcement->expects($this->once())->method('setLinkHash');
        $announcement->expects($this->once())->method('setStatus')->with(AnnouncementStatus::Sent);
        $announcement->expects($this->once())->method('setSentAt');
        $announcement->expects($this->once())->method('setRecipientCount')->with(2);

        // Arrange
        $notificationSettings = $this->createStub(NotificationSettings::class);
        $notificationSettings->method('isActive')->willReturn(true);

        // Arrange
        $subscriber1 = $this->createStub(User::class);
        $subscriber1->method('getLocale')->willReturn('en');
        $subscriber1->method('getNotificationSettings')->willReturn($notificationSettings);

        $subscriber2 = $this->createStub(User::class);
        $subscriber2->method('getLocale')->willReturn('en');
        $subscriber2->method('getNotificationSettings')->willReturn($notificationSettings);

        // Arrange
        $userRepoMock = $this->createMock(UserRepository::class);
        $userRepoMock->expects($this->once())->method('findAnnouncementSubscribers')->willReturn([$subscriber1, $subscriber2]);

        // Arrange
        $configService = $this->createStub(ConfigService::class);
        $configService->method('getHost')->willReturn('https://example.com');

        // Arrange
        $announcementEmailMock = $this->createMock(AnnouncementEmail::class);
        $announcementEmailMock->expects($this->exactly(2))->method('send')->willReturn(1);

        // Arrange
        $emMock = $this->createMock(EntityManagerInterface::class);
        $emMock->expects($this->once())->method('persist')->with($announcement);
        $emMock->expects($this->once())->method('flush');

        $subject = new AnnouncementService(
            em: $emMock,
            userRepo: $userRepoMock,
            configService: $configService,
            templates: $this->createStub(TemplatesInterface::class),
            announcementEmail: $announcementEmailMock,
            audience: new AudienceFilterService([]),
            announcementRepo: $this->createStub(AnnouncementRepository::class),
            imageRepo: $this->createStub(ImageRepository::class),
        );

        // Act
        $result = $subject->send($announcement);

        // Assert
        static::assertSame(2, $result);
    }

    public function testTheMailedLinkUsesTheConfiguredHost(): void
    {
        // Arrange
        $cmsPage = $this->createStub(Cms::class);
        $cmsPage->method('getPageTitle')->willReturn('Test Title');
        $cmsPage->method('getBlocks')->willReturn(new ArrayCollection());
        $announcement = $this->createStub(Announcement::class);
        $announcement->method('isDraft')->willReturn(true);
        $announcement->method('getCmsPage')->willReturn($cmsPage);
        $announcement->method('getLinkHash')->willReturn('abc123');
        $notificationSettings = $this->createStub(NotificationSettings::class);
        $notificationSettings->method('isActive')->willReturn(true);
        $subscriber = $this->createStub(User::class);
        $subscriber->method('getLocale')->willReturn('en');
        $subscriber->method('getNotificationSettings')->willReturn($notificationSettings);
        $userRepo = $this->createStub(UserRepository::class);
        $userRepo->method('findAnnouncementSubscribers')->willReturn([$subscriber]);
        $configService = $this->createStub(ConfigService::class);
        $configService->method('getHost')->willReturn('https://platform.example.org/');
        $mailedUrls = [];
        $announcementEmail = $this->createStub(AnnouncementEmail::class);
        $announcementEmail
            ->method('send')
            ->willReturnCallback(static function (array $context) use (&$mailedUrls): int {
                $mailedUrls[] = $context['announcementUrl'];

                return 1;
            });
        $subject = new AnnouncementService(
            em: $this->createStub(EntityManagerInterface::class),
            userRepo: $userRepo,
            configService: $configService,
            templates: $this->createStub(TemplatesInterface::class),
            announcementEmail: $announcementEmail,
            audience: new AudienceFilterService([]),
            announcementRepo: $this->createStub(AnnouncementRepository::class),
            imageRepo: $this->createStub(ImageRepository::class),
        );

        // Act
        $subject->send($announcement);

        // Assert
        static::assertSame(['https://platform.example.org/en/announcement/abc123'], $mailedUrls);
    }

    public function testSendFiltersOutUsersWithDisabledNotifications(): void
    {
        // Arrange
        $cmsPage = $this->createStub(Cms::class);
        $cmsPage->method('getPageTitle')->willReturn('Test Title');
        $cmsPage->method('getBlocks')->willReturn(new ArrayCollection([]));

        // Arrange
        $announcement = $this->createMock(Announcement::class);
        $announcement->method('isDraft')->willReturn(true);
        $announcement->method('getCmsPage')->willReturn($cmsPage);
        $announcement->expects($this->once())->method('setRecipientCount')->with(1);

        // Arrange
        $enabledSettings = $this->createStub(NotificationSettings::class);
        $enabledSettings->method('isActive')->willReturn(true);

        $disabledSettings = $this->createStub(NotificationSettings::class);
        $disabledSettings->method('isActive')->willReturn(false);

        // Arrange
        $enabledSubscriber = $this->createStub(User::class);
        $enabledSubscriber->method('getLocale')->willReturn('en');
        $enabledSubscriber->method('getNotificationSettings')->willReturn($enabledSettings);

        $disabledSubscriber = $this->createStub(User::class);
        $disabledSubscriber->method('getNotificationSettings')->willReturn($disabledSettings);

        // Arrange
        $userRepoMock = $this->createMock(UserRepository::class);
        $userRepoMock->expects($this->once())->method('findAnnouncementSubscribers')->willReturn([$enabledSubscriber, $disabledSubscriber]);

        // Arrange
        $announcementEmailMock = $this->createMock(AnnouncementEmail::class);
        $announcementEmailMock->expects($this->once())->method('send')->willReturn(1);

        $configService = $this->createStub(ConfigService::class);
        $configService->method('getHost')->willReturn('https://example.com');

        $subject = new AnnouncementService(
            em: $this->createStub(EntityManagerInterface::class),
            userRepo: $userRepoMock,
            configService: $configService,
            templates: $this->createStub(TemplatesInterface::class),
            announcementEmail: $announcementEmailMock,
            audience: new AudienceFilterService([]),
            announcementRepo: $this->createStub(AnnouncementRepository::class),
            imageRepo: $this->createStub(ImageRepository::class),
        );

        // Act
        $result = $subject->send($announcement);

        // Assert
        static::assertSame(1, $result);
    }

    public function testASubscriberTheMailerSkipsIsNotCountedAsARecipient(): void
    {
        // Arrange
        $cmsPage = $this->createStub(Cms::class);
        $cmsPage->method('getPageTitle')->willReturn('Test Title');
        $cmsPage->method('getBlocks')->willReturn(new ArrayCollection([]));

        $announcement = $this->createMock(Announcement::class);
        $announcement->method('isDraft')->willReturn(true);
        $announcement->method('getCmsPage')->willReturn($cmsPage);
        $announcement->expects($this->once())->method('setRecipientCount')->with(1);

        $settings = $this->createStub(NotificationSettings::class);
        $settings->method('isActive')->willReturn(true);

        $delivered = $this->createStub(User::class);
        $delivered->method('getLocale')->willReturn('en');
        $delivered->method('getNotificationSettings')->willReturn($settings);

        $blocklisted = $this->createStub(User::class);
        $blocklisted->method('getLocale')->willReturn('en');
        $blocklisted->method('getNotificationSettings')->willReturn($settings);

        $userRepo = $this->createStub(UserRepository::class);
        $userRepo->method('findAnnouncementSubscribers')->willReturn([$delivered, $blocklisted]);

        $announcementEmail = $this->createStub(AnnouncementEmail::class);
        $announcementEmail->method('send')->willReturnCallback(static fn(array $context): int => $context['user'] === $delivered ? 1 : 0);

        $subject = new AnnouncementService(
            em: $this->createStub(EntityManagerInterface::class),
            userRepo: $userRepo,
            configService: $this->createStub(ConfigService::class),
            templates: $this->createStub(TemplatesInterface::class),
            announcementEmail: $announcementEmail,
            audience: new AudienceFilterService([]),
            announcementRepo: $this->createStub(AnnouncementRepository::class),
            imageRepo: $this->createStub(ImageRepository::class),
        );

        // Act
        $result = $subject->send($announcement);

        // Assert
        static::assertSame(1, $result);
    }

    public function testGetPreviewContextReturnsCorrectData(): void
    {
        // Arrange
        $textBlock = $this->createStub(CmsBlock::class);
        $textBlock->method('getLanguage')->willReturn('en');
        $textBlock->method('getType')->willReturn(CmsBlockType::Text);
        $textBlock->method('getJson')->willReturn(['content' => 'Preview content']);
        $textBlock->method('getImage')->willReturn(null);

        // Arrange
        $cmsPage = $this->createStub(Cms::class);
        $cmsPage->method('getPageTitle')->willReturn('Preview Title');
        $cmsPage->method('getBlocks')->willReturn(new ArrayCollection([$textBlock]));

        // Arrange
        $announcement = $this->createStub(Announcement::class);
        $announcement->method('getId')->willReturn(123);
        $announcement->method('getLinkHash')->willReturn('abc123hash');
        $announcement->method('getCmsPage')->willReturn($cmsPage);

        // Arrange
        $configService = $this->createStub(ConfigService::class);
        $configService->method('getHost')->willReturn('https://example.com');

        $subject = new AnnouncementService(
            em: $this->createStub(EntityManagerInterface::class),
            userRepo: $this->createStub(UserRepository::class),
            configService: $configService,
            templates: $this->createStub(TemplatesInterface::class),
            announcementEmail: $this->createStub(AnnouncementEmail::class),
            audience: new AudienceFilterService([]),
            announcementRepo: $this->createStub(AnnouncementRepository::class),
            imageRepo: $this->createStub(ImageRepository::class),
        );

        // Act
        $result = $subject->getPreviewContext($announcement, 'en');

        // Assert
        static::assertSame('Preview Title', $result['title']);
        static::assertStringContainsString('Preview content', $result['content']);
        static::assertSame('https://example.com/en/announcement/abc123hash', $result['announcementUrl']);
        static::assertSame('User', $result['username']);
        static::assertSame('https://example.com', $result['host']);
        static::assertSame('en', $result['lang']);
    }

    public function testGetPreviewContextUsesPreviewHashWhenLinkHashIsNull(): void
    {
        // Arrange
        $announcement = $this->createStub(Announcement::class);
        $announcement->method('getId')->willReturn(42);
        $announcement->method('getLinkHash')->willReturn(null);
        $announcement->method('getCmsPage')->willReturn(null);

        // Arrange
        $configService = $this->createStub(ConfigService::class);
        $configService->method('getHost')->willReturn('https://example.com');

        $subject = new AnnouncementService(
            em: $this->createStub(EntityManagerInterface::class),
            userRepo: $this->createStub(UserRepository::class),
            configService: $configService,
            templates: $this->createStub(TemplatesInterface::class),
            announcementEmail: $this->createStub(AnnouncementEmail::class),
            audience: new AudienceFilterService([]),
            announcementRepo: $this->createStub(AnnouncementRepository::class),
            imageRepo: $this->createStub(ImageRepository::class),
        );

        // Act
        $result = $subject->getPreviewContext($announcement, 'en');

        // Assert
        static::assertSame('https://example.com/en/announcement/preview-42', $result['announcementUrl']);
    }

    public function testGetPreviewContextHandlesMissingCmsPage(): void
    {
        // Arrange
        $announcement = $this->createStub(Announcement::class);
        $announcement->method('getId')->willReturn(1);
        $announcement->method('getLinkHash')->willReturn('hash');
        $announcement->method('getCmsPage')->willReturn(null);

        // Arrange
        $configService = $this->createStub(ConfigService::class);
        $configService->method('getHost')->willReturn('https://example.com');

        $subject = new AnnouncementService(
            em: $this->createStub(EntityManagerInterface::class),
            userRepo: $this->createStub(UserRepository::class),
            configService: $configService,
            templates: $this->createStub(TemplatesInterface::class),
            announcementEmail: $this->createStub(AnnouncementEmail::class),
            audience: new AudienceFilterService([]),
            announcementRepo: $this->createStub(AnnouncementRepository::class),
            imageRepo: $this->createStub(ImageRepository::class),
        );

        // Act
        $result = $subject->getPreviewContext($announcement, 'en');

        // Assert
        static::assertNull($result['title']);
        static::assertSame('', $result['content']);
    }

    public function testRenderPreviewReturnsRenderedSubjectAndBody(): void
    {
        // Arrange
        $cmsPage = $this->createStub(Cms::class);
        $cmsPage->method('getPageTitle')->willReturn('My Title');
        $cmsPage->method('getBlocks')->willReturn(new ArrayCollection([]));

        // Arrange
        $announcement = $this->createStub(Announcement::class);
        $announcement->method('getId')->willReturn(1);
        $announcement->method('getLinkHash')->willReturn('hash123');
        $announcement->method('getCmsPage')->willReturn($cmsPage);

        // Arrange
        $templates = $this->createMock(TemplatesInterface::class);
        $templates
            ->expects($this->once())
            ->method('render')
            ->with(EmailType::Announcement->value, 'en', static::callback(static fn(array $context): bool => $context['title'] === 'My Title'))
            ->willReturn(['subject' => 'Subject: My Title', 'body' => 'Body']);

        // Arrange
        $configService = $this->createStub(ConfigService::class);
        $configService->method('getHost')->willReturn('https://example.com');

        $subject = new AnnouncementService(
            em: $this->createStub(EntityManagerInterface::class),
            userRepo: $this->createStub(UserRepository::class),
            configService: $configService,
            templates: $templates,
            announcementEmail: $this->createStub(AnnouncementEmail::class),
            audience: new AudienceFilterService([]),
            announcementRepo: $this->createStub(AnnouncementRepository::class),
            imageRepo: $this->createStub(ImageRepository::class),
        );

        // Act
        $result = $subject->renderPreview($announcement, 'en');

        // Assert
        static::assertSame(['subject' => 'Subject: My Title', 'body' => 'Body'], $result);
    }

    public function testRenderContentIncludesImageBlock(): void
    {
        // Arrange
        $imageBlock = $this->createStub(CmsBlock::class);
        $imageBlock->method('getLanguage')->willReturn('en');
        $imageBlock->method('getType')->willReturn(CmsBlockType::Gallery);
        $imageBlock
            ->method('getJson')
            ->willReturn([
                'title' => '',
                'images' => [['id' => 1, 'hash' => 'imagehash123']],
            ]);

        // Arrange
        $cmsPage = $this->createStub(Cms::class);
        $cmsPage->method('getBlocks')->willReturn(new ArrayCollection([$imageBlock]));

        // Arrange
        $announcement = $this->createStub(Announcement::class);
        $announcement->method('getId')->willReturn(1);
        $announcement->method('getLinkHash')->willReturn('hash');
        $announcement->method('getCmsPage')->willReturn($cmsPage);

        // Arrange
        $configService = $this->createStub(ConfigService::class);
        $configService->method('getHost')->willReturn('https://example.com');

        $imageStub = $this->createStub(Image::class);
        $imageStub->method('getAltFor')->willReturn('Board game night "live"');
        $imageRepoStub = $this->createStub(ImageRepository::class);
        $imageRepoStub->method('findByIdsIndexed')->willReturn([1 => $imageStub]);

        $subject = new AnnouncementService(
            em: $this->createStub(EntityManagerInterface::class),
            userRepo: $this->createStub(UserRepository::class),
            configService: $configService,
            templates: $this->createStub(TemplatesInterface::class),
            announcementEmail: $this->createStub(AnnouncementEmail::class),
            audience: new AudienceFilterService([]),
            announcementRepo: $this->createStub(AnnouncementRepository::class),
            imageRepo: $imageRepoStub,
        );

        // Act
        $result = $subject->getPreviewContext($announcement, 'en');

        // Assert
        static::assertStringContainsString('imagehash123', $result['content']);
        static::assertStringContainsString('<img', $result['content']);
        static::assertStringContainsString('alt="Board game night &quot;live&quot;"', $result['content']);
    }

    public function testRenderContentSkipsBlocksForDifferentLocale(): void
    {
        // Arrange
        $enBlock = $this->createStub(CmsBlock::class);
        $enBlock->method('getLanguage')->willReturn('en');
        $enBlock->method('getType')->willReturn(CmsBlockType::Text);
        $enBlock->method('getJson')->willReturn(['content' => 'English content']);
        $enBlock->method('getImage')->willReturn(null);

        $deBlock = $this->createStub(CmsBlock::class);
        $deBlock->method('getLanguage')->willReturn('de');
        $deBlock->method('getType')->willReturn(CmsBlockType::Text);
        $deBlock->method('getJson')->willReturn(['content' => 'German content']);
        $deBlock->method('getImage')->willReturn(null);

        // Arrange
        $cmsPage = $this->createStub(Cms::class);
        $cmsPage->method('getBlocks')->willReturn(new ArrayCollection([$enBlock, $deBlock]));

        // Arrange
        $announcement = $this->createStub(Announcement::class);
        $announcement->method('getId')->willReturn(1);
        $announcement->method('getLinkHash')->willReturn('hash');
        $announcement->method('getCmsPage')->willReturn($cmsPage);

        // Arrange
        $configService = $this->createStub(ConfigService::class);
        $configService->method('getHost')->willReturn('https://example.com');

        $subject = new AnnouncementService(
            em: $this->createStub(EntityManagerInterface::class),
            userRepo: $this->createStub(UserRepository::class),
            configService: $configService,
            templates: $this->createStub(TemplatesInterface::class),
            announcementEmail: $this->createStub(AnnouncementEmail::class),
            audience: new AudienceFilterService([]),
            announcementRepo: $this->createStub(AnnouncementRepository::class),
            imageRepo: $this->createStub(ImageRepository::class),
        );

        // Act
        $result = $subject->getPreviewContext($announcement, 'en');

        // Assert
        static::assertStringContainsString('English content', $result['content']);
        static::assertStringNotContainsString('German content', $result['content']);
    }

    public function testRenderContentShowsErrorWhenNoContentForLocale(): void
    {
        // Arrange
        $deBlock = $this->createStub(CmsBlock::class);
        $deBlock->method('getLanguage')->willReturn('de');
        $deBlock->method('getType')->willReturn(CmsBlockType::Text);
        $deBlock->method('getJson')->willReturn(['content' => 'German content']);
        $deBlock->method('getImage')->willReturn(null);

        // Arrange
        $cmsPage = $this->createStub(Cms::class);
        $cmsPage->method('getBlocks')->willReturn(new ArrayCollection([$deBlock]));

        // Arrange
        $announcement = $this->createStub(Announcement::class);
        $announcement->method('getId')->willReturn(1);
        $announcement->method('getLinkHash')->willReturn('hash');
        $announcement->method('getCmsPage')->willReturn($cmsPage);

        // Arrange
        $configService = $this->createStub(ConfigService::class);
        $configService->method('getHost')->willReturn('https://example.com');

        $subject = new AnnouncementService(
            em: $this->createStub(EntityManagerInterface::class),
            userRepo: $this->createStub(UserRepository::class),
            configService: $configService,
            templates: $this->createStub(TemplatesInterface::class),
            announcementEmail: $this->createStub(AnnouncementEmail::class),
            audience: new AudienceFilterService([]),
            announcementRepo: $this->createStub(AnnouncementRepository::class),
            imageRepo: $this->createStub(ImageRepository::class),
        );

        // Act
        $result = $subject->getPreviewContext($announcement, 'en');

        // Assert
        static::assertStringContainsString('ERROR', $result['content']);
        static::assertStringContainsString('[en]', $result['content']);
    }

    public static function provideTextMapBlocks(): iterable
    {
        yield 'map with marker label links under that label' => [
            ['content' => 'Meet at the park', 'latitude' => '52.52', 'longitude' => '13.405', 'zoom' => '12', 'markerLabel' => 'Tom & Jerry\'s'],
            '<p>Meet at the park</p>'
                . "\n"
                . '<p><a href="https://www.openstreetmap.org/?mlat=52.52&amp;mlon=13.405#map=12/52.52/13.405">Tom &amp; Jerry&apos;s</a></p>',
        ];
        yield 'map without marker label falls back to OpenStreetMap' => [
            ['content' => 'Meet at the park', 'latitude' => '52.52', 'longitude' => '13.405'],
            '<p>Meet at the park</p>'
                . "\n"
                . '<p><a href="https://www.openstreetmap.org/?mlat=52.52&amp;mlon=13.405#map=15/52.52/13.405">OpenStreetMap</a></p>',
        ];
        yield 'invalid coordinates render the text only' => [
            ['content' => 'Meet at the park', 'latitude' => '123', 'longitude' => '13.405', 'markerLabel' => 'Park'],
            '<p>Meet at the park</p>',
        ];
    }

    #[DataProvider('provideTextMapBlocks')]
    public function testRenderContentRendersTextMapBlockWithMapLink(array $json, string $expected): void
    {
        // Arrange
        $block = $this->createStub(CmsBlock::class);
        $block->method('getLanguage')->willReturn('en');
        $block->method('getType')->willReturn(CmsBlockType::TextMap);
        $block->method('getJson')->willReturn($json);
        $subject = $this->createPreviewSubject();

        // Act
        $result = $subject->getPreviewContext($this->createAnnouncementWithBlocks([$block]), 'en');

        // Assert
        static::assertSame($expected, $result['content']);
    }

    public function testRenderContentTreatsBlocksWithoutEmailRenderingAsMissingContent(): void
    {
        // Arrange
        $block = $this->createStub(CmsBlock::class);
        $block->method('getLanguage')->willReturn('en');
        $block->method('getType')->willReturn(CmsBlockType::Hero);
        $block->method('getJson')->willReturn(['title' => 'Welcome']);
        $subject = $this->createPreviewSubject();

        // Act
        $result = $subject->getPreviewContext($this->createAnnouncementWithBlocks([$block]), 'en');

        // Assert
        static::assertSame('ERROR: The CMS page has no content for the language [en]', $result['content']);
    }

    private function createPreviewSubject(): AnnouncementService
    {
        $configService = $this->createStub(ConfigService::class);
        $configService->method('getHost')->willReturn('https://example.com');

        return new AnnouncementService(
            em: $this->createStub(EntityManagerInterface::class),
            userRepo: $this->createStub(UserRepository::class),
            configService: $configService,
            templates: $this->createStub(TemplatesInterface::class),
            announcementEmail: $this->createStub(AnnouncementEmail::class),
            audience: new AudienceFilterService([]),
            announcementRepo: $this->createStub(AnnouncementRepository::class),
            imageRepo: $this->createStub(ImageRepository::class),
        );
    }

    private function createAnnouncementWithBlocks(array $blocks): Announcement
    {
        $cmsPage = $this->createStub(Cms::class);
        $cmsPage->method('getBlocks')->willReturn(new ArrayCollection($blocks));

        $announcement = $this->createStub(Announcement::class);
        $announcement->method('getId')->willReturn(1);
        $announcement->method('getLinkHash')->willReturn('hash');
        $announcement->method('getCmsPage')->willReturn($cmsPage);

        return $announcement;
    }
}
