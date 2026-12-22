<?php declare(strict_types=1);

namespace Module\Acknowledgement\Tests\Functional;

use Module\Acknowledgement\Contract\LocaleContent;
use Module\Acknowledgement\Contract\Outcome;
use Module\Acknowledgement\Contract\PageContent;
use Module\Acknowledgement\Internal\Answers;
use Module\Acknowledgement\Internal\Checksums;
use Module\Acknowledgement\Internal\Entity\Page;
use Module\Acknowledgement\Internal\Entity\Version;
use Module\Acknowledgement\Internal\Notification\ReviewProvider;
use Module\Acknowledgement\Internal\Repository\PageRepository;
use Module\Acknowledgement\Internal\Watchlist;
use Module\Acknowledgement\Tests\Stub\PageSource;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class MemberPageTest extends PageVersionTestCase
{
    private const string TOGGLE = 'a[data-action="acknowledgement-view-click"]';

    private Page $page;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service(PageSource::class)->publish(['en' => ['A']]);
        $this->page = $this->watched();
    }

    public function testTheReviewHubOnlyLeadsToThePageWhereTheMemberAnswers(): void
    {
        // Arrange
        $member = $this->member('Member');
        $version = $this->approve($this->page, ['en' => ['A']], consentRequired: true);
        $path = '/en/review/page-version/' . $version->getId();
        $this->client->loginUser($member);

        // Act
        $hub = $this->client->request('GET', '/en/profile/review');
        $approve = $this->client->request('GET', $path)->filter('a[href$="/acknowledge"]');
        $this->client->request('POST', (string) $approve->attr('href'), ['_token' => $approve->attr('data-csrf-token')]);
        $answeredHub = $this->client->request('GET', '/en/profile/review');

        // Assert
        self::assertStringContainsString('Please read the updated Rules en', $hub->filter('.box')->text());
        self::assertSame([$path], $hub->filter('.box .buttons a')->extract(['href']));
        self::assertSame(Outcome::Acknowledged, $this->service(Answers::class)->find($version, $member)?->getOutcome());
        self::assertCount(0, $answeredHub->filter(sprintf('a[href="%s"]', $path)));
    }

    #[TestWith(['approveItem'])]
    #[TestWith(['denyItem'])]
    public function testTheReviewHubCannotAnswerForAVersion(string $action): void
    {
        // Arrange
        $member = $this->member('Member');
        $version = $this->approve($this->page, ['en' => ['A']], consentRequired: true);

        // Assert
        $this->expectException(AccessDeniedException::class);

        // Act
        $this->service(ReviewProvider::class)->{$action}($member, (string) $version->getId());
    }

    public function testThePageShowsTheVersionInTheMembersLocale(): void
    {
        // Arrange
        $version = $this->approve($this->page, ['en' => ['English text'], 'de' => ['Deutscher Text']], consentRequired: true);
        $this->service(PageSource::class)->publish(['de' => ['Schon wieder anders']]);
        $this->client->loginUser($this->member('German', 'de'));

        // Act
        $crawler = $this->client->request('GET', '/en/review/page-version/' . $version->getId());

        // Assert
        self::assertResponseIsSuccessful();
        self::assertSame(['Deutscher Text'], $crawler->filter('.stub-block')->each(static fn($block): string => $block->text()));
    }

    #[TestWith([Outcome::Acknowledged])]
    #[TestWith([Outcome::Declined])]
    public function testTheFullTextSwitchesToTheChangesSinceTheVersionTheMemberAnsweredLast(Outcome $outcome): void
    {
        // Arrange
        $reader = $this->member('Reader');
        $first = $this->approve($this->page, ['en' => ['The old wording of it']], consentRequired: true);
        $this->service(Answers::class)->answer((int) $first->getId(), $reader, $outcome);
        $this->approve($this->page, ['en' => ['The skipped wording of it']], consentRequired: true);
        $third = $this->approve($this->page, ['en' => ['The new wording of it']], consentRequired: true, showDiff: true);
        $this->client->loginUser($reader);

        // Act
        $full = $this->client->request('GET', '/en/review/page-version/' . $third->getId());
        $diff = $this->client->click($full->filter(self::TOGGLE)->link());

        // Assert
        self::assertCount(0, $full->filter('del'));
        self::assertSame('The new wording of it', $full->filter('.stub-block')->text());
        self::assertSame('old', $diff->filter('del')->text());
        self::assertSame('new', $diff->filter('ins')->text());
        self::assertCount(0, $diff->filter('.stub-block'));
        self::assertCount(1, $diff->filter('a[href$="/acknowledge"]'));
    }

    public function testAMemberWhoNeverAnsweredComparesWithTheNewestEarlierVersion(): void
    {
        // Arrange
        $this->approve($this->page, ['en' => ['The oldest wording of it']]);
        $this->approve($this->page, ['en' => ['The old wording of it']]);
        $third = $this->approve($this->page, ['en' => ['The new wording of it']], consentRequired: true, showDiff: true);
        $this->client->loginUser($this->member('Newcomer'));

        // Act
        $diff = $this->client->request('GET', '/en/review/page-version/' . $third->getId() . '?changes=1');

        // Assert
        self::assertSame('old', $diff->filter('del')->text());
    }

    #[TestWith([false, true])]
    #[TestWith([true, false])]
    public function testThereIsNoSwitchWithoutAnOfferOrAnEarlierText(bool $hasEarlier, bool $showDiff): void
    {
        // Arrange
        if ($hasEarlier) {
            $this->approve($this->page, ['en' => ['Old']]);
        }
        $version = $this->approve($this->page, ['en' => ['New']], consentRequired: true, showDiff: $showDiff);
        $this->client->loginUser($this->member('Member'));

        // Act
        $crawler = $this->client->request('GET', '/en/review/page-version/' . $version->getId() . '?changes=1');

        // Assert
        self::assertCount(0, $crawler->filter(self::TOGGLE));
        self::assertSame('New', $crawler->filter('.stub-block')->text());
    }

    public function testDecliningFromThePageIsRecordedAndLeadsHome(): void
    {
        // Arrange
        $version = $this->approve($this->page, ['en' => ['A']], consentRequired: true);
        $this->client->loginUser($this->member('Member'));
        $path = '/en/review/page-version/' . $version->getId();
        $decline = $this->client->request('GET', $path)->filter('a[href$="/decline"]');

        // Act
        $this->client->request('POST', (string) $decline->attr('href'), ['_token' => $decline->attr('data-csrf-token')]);

        // Assert
        self::assertResponseRedirects('/en/');
        $crawler = $this->client->request('GET', $path);
        self::assertCount(1, $crawler->filter('.tag.is-danger'));
        self::assertCount(0, $crawler->filter('a[href$="/decline"]'));
    }

    public function testAnAnswerLeadsBackToTheReviewHubWhileSomethingIsWaitingThere(): void
    {
        // Arrange
        $first = $this->approve($this->page, ['en' => ['A']], consentRequired: true);
        $second = $this->approvedSecondPage();
        $this->client->loginUser($this->member('Member'));

        // Act
        $targets = [];
        foreach ([$first, $second] as $version) {
            $acknowledge = $this->client->request('GET', '/en/review/page-version/' . $version->getId())->filter('a[href$="/acknowledge"]');
            $this->client->request('POST', (string) $acknowledge->attr('href'), ['_token' => $acknowledge->attr('data-csrf-token')]);
            $targets[] = $this->client->getResponse()->headers->get('Location');
        }

        // Assert
        self::assertSame(['/en/profile/review', '/en/'], $targets);
    }

    public function testAVersionWithoutATitleIsNamedByItsSlug(): void
    {
        // Arrange
        $source = $this->service(PageSource::class);
        $source->pages[PageSource::PAGE] = new PageContent(['en' => new LocaleContent('', [])]);
        $checksum = $this->service(Checksums::class)->ofPage($source->pages[PageSource::PAGE]);
        $this->service(Watchlist::class)->approve($this->page, $checksum, true, false, $this->admin);
        $this->client->loginUser($this->member('Member'));

        // Act
        $crawler = $this->client->request('GET', '/en/profile/review');

        // Assert
        self::assertStringContainsString('Please read the updated rules-' . PageSource::PAGE, $crawler->filter('.box')->text());
    }

    public function testAMemberWhoIsNotAskedHasNoPage(): void
    {
        // Arrange
        $version = $this->approve($this->page, ['en' => ['A']], consentRequired: true);
        $this->client->loginUser($this->member('Later', registeredAt: '+1 hour'));

        // Act
        $this->client->request('GET', '/en/review/page-version/' . $version->getId());

        // Assert
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnAnswerWithoutAValidTokenIsRefused(): void
    {
        // Arrange
        $member = $this->member('Member');
        $version = $this->approve($this->page, ['en' => ['A']], consentRequired: true);
        $this->client->loginUser($member);

        // Act
        $this->client->request('POST', '/en/review/page-version/' . $version->getId() . '/acknowledge', ['_token' => 'wrong']);

        // Assert
        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->service(Answers::class)->find($version, $member));
    }

    private function approvedSecondPage(): Version
    {
        $pageId = PageSource::PAGE + 1;
        $source = $this->service(PageSource::class);
        $source->publish(['en' => ['B']], $pageId);
        $watchlist = $this->service(Watchlist::class);
        self::assertTrue($watchlist->watch($pageId, $this->admin));
        $page = $this->service(PageRepository::class)->findByCmsId($pageId);
        self::assertNotNull($page);
        $version = $watchlist->approve($page, $this->service(Checksums::class)->ofPage($source->pages[$pageId]), true, false, $this->admin);
        self::assertNotNull($version);

        return $version;
    }
}
