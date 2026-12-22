<?php declare(strict_types=1);

namespace Module\Acknowledgement\Tests\Functional;

use Module\Acknowledgement\Contract\Outcome;
use Module\Acknowledgement\Internal\Answers;
use Module\Acknowledgement\Internal\Repository\PageRepository;
use Module\Acknowledgement\Internal\Repository\VersionRepository;
use Module\Acknowledgement\Tests\Stub\PageSource;

final class AdminPagesTest extends PageVersionTestCase
{
    public function testAMemberWhoIsNoAdminIsRefusedEverywhere(): void
    {
        // Arrange
        $this->service(PageSource::class)->publish(['en' => ['A']]);
        $id = $this->watched()->getId();
        $this->client->loginUser($this->member('Member'));

        // Act
        $codes = [];
        foreach (['', '/configure', '/' . $id, '/' . $id . '/versions/1'] as $path) {
            $this->client->request('GET', self::BASE . $path);
            $codes[] = $this->client->getResponse()->getStatusCode();
        }
        foreach (['/configure/watch', '/' . $id . '/approve', '/' . $id . '/unwatch'] as $path) {
            $this->client->request('POST', self::BASE . $path);
            $codes[] = $this->client->getResponse()->getStatusCode();
        }

        // Assert
        self::assertSame([403], array_values(array_unique($codes)));
    }

    public function testAnAdminWatchesAPageFromTheDropdown(): void
    {
        // Arrange
        $this->service(PageSource::class)->publish(['en' => ['A']]);
        $this->client->loginUser($this->admin);
        $form = $this->client
            ->request('GET', self::BASE . '/configure')
            ->filter('form[action$="/configure/watch"]')
            ->form();
        $form['page'] = (string) PageSource::PAGE;

        // Act
        $this->client->submit($form);

        // Assert
        self::assertResponseRedirects(self::BASE . '/configure');
        self::assertNotNull($this->service(PageRepository::class)->findByCmsId(PageSource::PAGE));
        $crawler = $this->client->request('GET', self::BASE);
        self::assertStringContainsString('no locked version', $crawler->filter('table')->text());
    }

    public function testTheDetailApprovesWhatItShows(): void
    {
        // Arrange
        $this->service(PageSource::class)->publish(['en' => ['A']]);
        $page = $this->watched();
        $this->client->loginUser($this->admin);
        $form = $this->client
            ->request('GET', self::BASE . '/' . $page->getId())
            ->filter('form[action$="/approve"]')
            ->form();
        $form['show_diff'] = '1';

        // Act
        $this->client->submit($form);

        // Assert
        $version = $this->service(VersionRepository::class)->findNewest($page);
        self::assertSame(1, $version?->getNumber());
        self::assertFalse($version->isConsentRequired());
        self::assertFalse($version->isShowDiff(), 'a diff without consent has nobody to show it to');
        $crawler = $this->client->request('GET', self::BASE . '/' . $page->getId());
        self::assertCount(0, $crawler->filter('form[action$="/approve"]'));
    }

    public function testAChangedPageShowsTheChangedBlockOpenAndTheRestCollapsed(): void
    {
        // Arrange
        $this->service(PageSource::class)->publish(['en' => ['A', 'B']]);
        $page = $this->watched();
        $this->approve($page, ['en' => ['Stays', 'The old wording of it']]);
        $this->service(PageSource::class)->publish(['en' => ['Stays', 'The new wording of it']]);
        $this->client->loginUser($this->admin);

        // Act
        $crawler = $this->client->request('GET', self::BASE . '/' . $page->getId());

        // Assert
        self::assertStringContainsString('is-hidden', (string) $crawler->filter('#block-en-0')->attr('class'));
        self::assertStringNotContainsString('is-hidden', (string) $crawler->filter('#block-en-1')->attr('class'));
        self::assertSame('old', $crawler->filter('#block-en-1 del')->text());
        self::assertSame('new', $crawler->filter('#block-en-1 ins')->text());
    }

    public function testThePagesListWhoAnsweredAndWhoDidNot(): void
    {
        // Arrange
        $this->service(PageSource::class)->publish(['en' => ['A']]);
        $page = $this->watched();
        $reader = $this->member('Reader');
        $decliner = $this->member('Decliner');
        $this->member('Silent');
        $version = $this->approve($page, ['en' => ['A']], consentRequired: true);
        $this->service(Answers::class)->answer((int) $version->getId(), $reader, Outcome::Acknowledged);
        $this->service(Answers::class)->answer((int) $version->getId(), $decliner, Outcome::Declined);
        $this->client->loginUser($this->admin);

        // Act
        $crawler = $this->client->request('GET', self::BASE . '/' . $page->getId() . '/versions/1');

        // Assert
        self::assertResponseIsSuccessful();
        $tables = $crawler->filter('table')->each(static fn($table): string => $table->text());
        self::assertStringContainsString('Reader', $tables[0]);
        self::assertStringContainsString('Decliner', $tables[1]);
        self::assertStringContainsString('Silent', $tables[2]);
        self::assertStringNotContainsString('Reader', $tables[2]);
    }

    public function testAPageMembersWereAskedAboutStaysWatched(): void
    {
        // Arrange
        $source = $this->service(PageSource::class);
        $source->publish(['en' => ['B']], PageSource::PAGE + 1);
        $source->publish(['en' => ['A']]);
        $page = $this->watched();
        $this->client->loginUser($this->admin);
        $link = $this->client->request('GET', self::BASE . '/configure')->filter('a[href$="/unwatch"]');
        $this->approve($page, ['en' => ['A']], consentRequired: true);

        // Act
        $this->client->request('POST', (string) $link->attr('href'), ['_token' => $link->attr('data-csrf-token')]);

        // Assert
        self::assertResponseRedirects(self::BASE . '/configure');
        self::assertNotNull($this->service(PageRepository::class)->findByCmsId(PageSource::PAGE));
    }

    public function testAPageNobodyWasAskedAboutCanBeUnwatched(): void
    {
        // Arrange
        $this->service(PageSource::class)->publish(['en' => ['A']]);
        $this->approve($this->watched(), ['en' => ['A']]);
        $this->client->loginUser($this->admin);
        $link = $this->client->request('GET', self::BASE . '/configure')->filter('a[href$="/unwatch"]');

        // Act
        $this->client->request('POST', (string) $link->attr('href'), ['_token' => $link->attr('data-csrf-token')]);

        // Assert
        self::assertNull($this->service(PageRepository::class)->findByCmsId(PageSource::PAGE));
        self::assertSame([], $this->service(VersionRepository::class)->findAll());
    }
}
