<?php declare(strict_types=1);

namespace Module\Acknowledgement\Tests\Functional;

use App\Enum\EntityAction;
use App\Service\Notification\User\Level;
use App\Service\Notification\User\NotificationItem;
use Module\Acknowledgement\Internal\EntityActionHandler;
use Module\Acknowledgement\Internal\Notification\AdminSummaryProvider;
use Module\Acknowledgement\Internal\Notification\BellProvider;
use Module\Acknowledgement\Internal\Repository\PageRepository;
use Module\Acknowledgement\Internal\Repository\VersionRepository;
use Module\Acknowledgement\Internal\State;
use Module\Acknowledgement\Internal\Watchlist;
use Module\Acknowledgement\Tests\Stub\PageSource;

final class ApprovalTest extends PageVersionTestCase
{
    public function testAPageIsApprovedChangedEditedBackAndApprovedAgain(): void
    {
        // Arrange
        $watchlist = $this->service(Watchlist::class);
        $source = $this->service(PageSource::class);
        $source->publish(['en' => ['A', 'B']]);
        $page = $this->watched();
        $states = [$watchlist->stateOf($page)];

        // Act
        $first = $this->approve($page, ['en' => ['A', 'B']]);
        $states[] = $watchlist->stateOf($page);
        $source->publish(['en' => ['A', 'B changed']]);
        $states[] = $watchlist->stateOf($page);
        $source->publish(['en' => ['A', 'B']]);
        $states[] = $watchlist->stateOf($page);
        $second = $this->approve($page, ['en' => ['A', 'B changed']]);
        $states[] = $watchlist->stateOf($page);

        // Assert
        self::assertSame([State::Unapproved, State::Approved, State::Changed, State::Approved, State::Approved], $states);
        self::assertSame([1, 2], [$first->getNumber(), $second->getNumber()]);
        self::assertCount(2, $this->service(VersionRepository::class)->findHistory($page));
    }

    public function testAVersionKeepsTheTextAfterThePageMovedOn(): void
    {
        // Arrange
        $this->service(PageSource::class)->publish(['en' => ['A']]);
        $page = $this->watched();
        $versionId = $this->approve($page, ['en' => ['Old text'], 'de' => ['Alter Text']])->getId();
        $this->service(PageSource::class)->publish(['en' => ['New text']]);
        $this->em()->clear();

        // Act
        $content = $this->service(VersionRepository::class)->find($versionId)?->getContent();

        // Assert
        self::assertSame(['Old text'], array_column($content->locales['en']->blocks ?? [], 'plainText'));
        self::assertSame(['Alter Text'], array_column($content->locales['de']->blocks ?? [], 'plainText'));
        self::assertSame('Rules de', $content->locales['de']->title ?? null);
    }

    public function testAnApprovalOfAnotherTextThanTheReviewedOneIsRefused(): void
    {
        // Arrange
        $this->service(PageSource::class)->publish(['en' => ['A']]);
        $page = $this->watched();

        // Act
        $version = $this->service(Watchlist::class)->approve($page, str_repeat('0', 64), false, false, $this->admin);

        // Assert
        self::assertNull($version);
        self::assertSame(State::Unapproved, $this->service(Watchlist::class)->stateOf($page));
    }

    public function testAPageWhoseSourceIsGoneKeepsItsVersions(): void
    {
        // Arrange
        $this->service(PageSource::class)->publish(['en' => ['A']]);
        $page = $this->watched();
        $this->approve($page, ['en' => ['A']], consentRequired: true);

        // Act
        $this->service(PageSource::class)->pages = [];

        // Assert
        self::assertSame(State::Removed, $this->service(Watchlist::class)->stateOf($page));
        self::assertSame('Rules en', $this->service(Watchlist::class)->title($page, 'en'));
        self::assertCount(1, $this->service(VersionRepository::class)->findHistory($page));
    }

    public function testTheBellWarnsAnAdminPerState(): void
    {
        // Arrange
        $bell = $this->service(BellProvider::class);
        $source = $this->service(PageSource::class);
        $source->publish(['en' => ['A']]);
        $page = $this->watched();
        $levels = fn(): array => array_map(static fn(NotificationItem $item): Level => $item->level, $bell->getNotifications($this->admin));

        // Act
        $unapproved = $levels();
        $this->approve($page, ['en' => ['A']]);
        $approved = $levels();
        $source->publish(['en' => ['A changed']]);
        $changed = $levels();

        // Assert
        self::assertSame([[Level::Warning], [], [Level::Action]], [$unapproved, $approved, $changed]);
        self::assertSame([], $bell->getNotifications($this->member('Member')));
    }

    public function testTheSummaryMailCountsAnEditAsNews(): void
    {
        // Arrange
        $summary = $this->service(AdminSummaryProvider::class);
        $this->service(PageSource::class)->publish(['en' => ['A']]);
        $page = $this->watched();
        $this->approve($page, ['en' => ['A']]);
        $quiet = $summary->getLatestPendingAt();
        $this->service(PageSource::class)->publish(['en' => ['A changed']]);

        // Act
        $this->service(EntityActionHandler::class)->onEntityAction(EntityAction::UpdateCmsBlock, PageSource::PAGE);
        $this->em()->clear();

        // Assert
        self::assertNull($quiet);
        self::assertCount(1, $summary->getPendingItems($this->admin));
        $editedAt = $this->service(PageRepository::class)->findByCmsId(PageSource::PAGE)?->getEditedAt();
        self::assertNotNull($editedAt);
        self::assertEquals($editedAt, $summary->getLatestPendingAt());
    }
}
