<?php declare(strict_types=1);

namespace App\Service\Cms;

use App\Emails\Types\AnnouncementEmail;
use App\Entity\Announcement;
use App\Entity\BlockType\Gallery as GalleryType;
use App\Entity\BlockType\Text as TextType;
use App\Entity\BlockType\TextMap as TextMapType;
use App\Entity\Cms;
use App\Entity\User;
use App\Enum\AnnouncementStatus;
use App\Enum\CmsBlock\CmsBlockType;
use App\Enum\EmailType;
use App\Filter\Email\AudienceFilterService;
use App\Repository\AnnouncementRepository;
use App\Repository\ImageRepository;
use App\Repository\UserRepository;
use App\Service\Config\ConfigService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Module\Email\Contract\TemplatesInterface;
use RuntimeException;

readonly class AnnouncementService
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserRepository $userRepo,
        private ConfigService $configService,
        private TemplatesInterface $templates,
        private AnnouncementEmail $announcementEmail,
        private AudienceFilterService $audience,
        private AnnouncementRepository $announcementRepo,
        private ImageRepository $imageRepo,
    ) {}

    /**
     * @return Announcement[]
     */
    public function findAllOrderedByDate(): array
    {
        return $this->announcementRepo->findAllOrderedByDate();
    }

    public function findByLinkHash(string $hash): ?Announcement
    {
        return $this->announcementRepo->findByLinkHash($hash);
    }

    public function findByCmsPage(int $cmsPageId): ?Announcement
    {
        return $this->announcementRepo->findByCmsPage($cmsPageId);
    }

    public function send(Announcement $announcement): int
    {
        if (!$announcement->isDraft()) {
            throw new RuntimeException('Announcement has already been sent');
        }

        $cmsPage = $announcement->getCmsPage();
        if (!$cmsPage instanceof Cms) {
            throw new RuntimeException('Announcement must have a CMS page linked before sending');
        }

        $announcement->setLinkHash($this->generateLinkHash());

        $subscribers = $this->getAnnouncementSubscribers();
        $recipientCount = 0;
        foreach ($subscribers as $subscriber) {
            $renderedContent = $this->renderContent($cmsPage, $subscriber->getLocale());
            $recipientCount += $this->announcementEmail->send([
                'user' => $subscriber,
                'renderedContent' => $renderedContent,
                'announcementUrl' => $this->announcementUrl((string) $announcement->getLinkHash(), $subscriber->getLocale()),
            ], flush: false);
        }

        $announcement->setStatus(AnnouncementStatus::Sent);
        $announcement->setSentAt(new DateTimeImmutable());
        $announcement->setRecipientCount($recipientCount);

        $this->em->persist($announcement);
        $this->em->flush();

        return $recipientCount;
    }

    public function getPreviewContext(Announcement $announcement, string $locale = 'en'): array
    {
        $linkHash = $announcement->getLinkHash() ?? 'preview-' . $announcement->getId();
        $cmsPage = $announcement->getCmsPage();

        $renderedContent = $cmsPage instanceof Cms ? $this->renderContent($cmsPage, $locale) : ['title' => null, 'content' => ''];

        return [
            'title' => $renderedContent['title'],
            'content' => $renderedContent['content'],
            'announcementUrl' => $this->announcementUrl($linkHash, $locale),
            'username' => 'User',
            'host' => $this->configService->getHost(),
            'lang' => $locale,
        ];
    }

    public function renderPreview(Announcement $announcement, string $locale = 'en'): array
    {
        return $this->templates->render(EmailType::Announcement->value, $locale, $this->getPreviewContext($announcement, $locale));
    }

    /**
     * @return User[]
     */
    private function getAnnouncementSubscribers(): array
    {
        $subscribers = $this->audience->installationWideAudience($this->userRepo->findAnnouncementSubscribers());

        return array_filter($subscribers, static fn(User $user) => $user->getNotificationSettings()->isActive('announcements'));
    }

    private function announcementUrl(string $hash, string $locale): string
    {
        return sprintf('%s/%s/announcement/%s', rtrim($this->configService->getHost(), '/'), $locale, $hash);
    }

    private function generateLinkHash(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * @return array{title: string|null, content: string}
     */
    private function renderContent(Cms $cmsPage, string $locale): array
    {
        $title = $cmsPage->getPageTitle($locale) ?? "ERROR: The CMS page has no title for the language [{$locale}]";
        $contentParts = [];

        foreach ($cmsPage->getBlocks() as $block) {
            if ($block->getLanguage() !== $locale) {
                continue;
            }

            match ($block->getType()) {
                CmsBlockType::Text => $contentParts[] = '<p>' . TextType::fromJson($block->getJson())->content . '</p>',
                CmsBlockType::Gallery => $contentParts[] = $this->renderGalleryBlock(GalleryType::fromJson($block->getJson()), $locale),
                CmsBlockType::TextMap => $contentParts[] = $this->renderTextMapBlock(TextMapType::fromJson($block->getJson())),
                default => null,
            };
        }

        if ($contentParts === []) {
            $contentParts[] = "ERROR: The CMS page has no content for the language [{$locale}]";
        }

        return [
            'title' => $title,
            'content' => implode("\n", array_filter($contentParts)),
        ];
    }

    private function renderTextMapBlock(TextMapType $mapBlock): string
    {
        $parts = ['<p>' . $mapBlock->content . '</p>'];
        if ($mapBlock->hasMap()) {
            $url = sprintf(
                'https://www.openstreetmap.org/?mlat=%s&amp;mlon=%s#map=%d/%s/%s',
                $mapBlock->latitude,
                $mapBlock->longitude,
                $mapBlock->zoom,
                $mapBlock->latitude,
                $mapBlock->longitude,
            );
            $label = $mapBlock->markerLabel !== '' ? $mapBlock->markerLabel : 'OpenStreetMap';
            $parts[] = sprintf('<p><a href="%s">%s</a></p>', $url, htmlspecialchars($label, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        return implode("\n", $parts);
    }

    private function renderGalleryBlock(GalleryType $galleryBlock, string $locale): string
    {
        $imageIds = array_column($galleryBlock->images, 'id');
        $images = $this->imageRepo->findByIdsIndexed(array_map(intval(...), $imageIds));
        $parts = [];
        foreach ($galleryBlock->images as $item) {
            $url = $this->configService->getHost() . '/images/thumbnails/' . $item['hash'] . '_600x400.webp';
            $alt = $images[(int) ($item['id'] ?? 0)]?->getAltFor($locale) ?? '';
            $parts[] = sprintf('<p><img src="%s" alt="%s" style="max-width: 100%%; height: auto;"></p>', $url, htmlspecialchars($alt, ENT_QUOTES));
        }

        return implode("\n", $parts);
    }
}
