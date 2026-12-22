<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal;

use App\Activity\ActivityService;
use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Module\Acknowledgement\Contract\PageContent;
use Module\Acknowledgement\Contract\PageSourceInterface;
use Module\Acknowledgement\Internal\Activity\Approved;
use Module\Acknowledgement\Internal\Activity\Unwatched;
use Module\Acknowledgement\Internal\Entity\Block;
use Module\Acknowledgement\Internal\Entity\Page;
use Module\Acknowledgement\Internal\Entity\Version;
use Module\Acknowledgement\Internal\Repository\PageRepository;
use Module\Acknowledgement\Internal\Repository\VersionRepository;
use Symfony\Component\Clock\ClockInterface;

final readonly class Watchlist
{
    public function __construct(
        private EntityManagerInterface $em,
        private PageRepository $pages,
        private VersionRepository $versions,
        private PageSourceInterface $source,
        private Checksums $checksums,
        private Audience $audience,
        private ActivityService $activity,
        private ClockInterface $clock,
    ) {}

    /**
     * @return list<Page>
     */
    public function pages(): array
    {
        return $this->pages->findInOrder();
    }

    public function find(int $id): ?Page
    {
        return $this->pages->find($id);
    }

    public function watch(int $cmsId, User $admin): bool
    {
        if ($this->source->find($cmsId) === null || $this->pages->findByCmsId($cmsId) !== null) {
            return false;
        }

        $this->em->persist(new Page($cmsId, (int) $admin->getId(), $this->clock->now()));
        $this->em->flush();

        return true;
    }

    public function mayUnwatch(Page $page): bool
    {
        return $this->versions->findNewestAsking($page) === null;
    }

    public function unwatch(Page $page, User $admin): bool
    {
        if (!$this->mayUnwatch($page)) {
            return false;
        }

        $title = $this->title($page, 'en');
        $this->em->remove($page);
        $this->em->flush();
        $this->activity->log(Unwatched::TYPE, $admin, ['page_title' => $title]);

        return true;
    }

    public function stateOf(Page $page): State
    {
        return $this->compareState($this->source->content($page->getCmsId()), $this->versions->findNewest($page));
    }

    public function title(Page $page, string $locale): string
    {
        $live = $this->source->find($page->getCmsId());
        if ($live !== null) {
            return $live->title($locale);
        }

        $title = $this->versions->findNewest($page)?->getTitle($locale) ?? '';

        return $title === '' ? '#' . $page->getCmsId() : $title;
    }

    public function versionTitle(Version $version, string $locale): string
    {
        $title = $version->getTitle($locale);

        return $title === '' ? $this->title($version->getPage(), $locale) : $title;
    }

    public function approve(Page $page, string $reviewedChecksum, bool $consentRequired, bool $showDiff, User $admin, bool $mandatory = false): ?Version
    {
        $version = $this->em->wrapInTransaction(function () use ($page, $reviewedChecksum, $consentRequired, $showDiff, $admin, $mandatory): ?Version {
            $this->em->lock($page, LockMode::PESSIMISTIC_WRITE);
            $content = $this->source->content($page->getCmsId());
            $newest = $this->versions->findNewest($page);
            if ($content === null || !$this->compareState($content, $newest)->isApprovable()) {
                return null;
            }
            if (!hash_equals($this->checksums->ofPage($content), $reviewedChecksum)) {
                return null;
            }

            $number = ($newest?->getNumber() ?? 0) + 1;
            $version = $this->copy(
                $page,
                $number,
                $content,
                $consentRequired,
                $consentRequired && $showDiff,
                $admin,
                $consentRequired && $mandatory && $this->audience->isEveryone($page),
            );
            $this->em->persist($version);

            return $version;
        });

        if ($version instanceof Version) {
            $this->activity->log(Approved::TYPE, $admin, [
                'page_title' => $this->title($page, 'en'),
                'version' => (string) $version->getNumber(),
            ]);
        }

        return $version;
    }

    private function compareState(?PageContent $content, ?Version $newest): State
    {
        if ($content === null) {
            return State::Removed;
        }
        if ($newest === null) {
            return State::Unapproved;
        }

        return $newest->getChecksum() === $this->checksums->ofPage($content) ? State::Approved : State::Changed;
    }

    private function copy(Page $page, int $number, PageContent $content, bool $consentRequired, bool $showDiff, User $admin, bool $mandatory): Version
    {
        $titles = [];
        $localeChecksums = [];
        foreach ($content->locales as $locale => $localeContent) {
            $titles[$locale] = $localeContent->title;
            $localeChecksums[$locale] = $this->checksums->ofLocale($localeContent);
        }

        $version = new Version(
            $page,
            $number,
            $this->checksums->ofPage($content),
            $titles,
            $localeChecksums,
            $consentRequired,
            $showDiff,
            $this->clock->now(),
            (int) $admin->getId(),
            $mandatory,
        );
        foreach ($content->locales as $locale => $localeContent) {
            foreach ($localeContent->blocks as $position => $block) {
                $checksum = $this->checksums->ofBlock($position, $block);
                $version->addBlock(new Block($version, $locale, $position, $block->type, $block->payload, $block->plainText, $checksum));
            }
        }

        return $version;
    }
}
