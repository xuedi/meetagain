<?php declare(strict_types=1);

namespace Module\Acknowledgement\Tests\Functional;

use App\Entity\User;
use DateTimeImmutable;
use Module\Acknowledgement\Contract\AcknowledgementsInterface;
use Module\Acknowledgement\Contract\Outcome;
use Module\Acknowledgement\Internal\Answers;
use Module\Acknowledgement\Internal\Entity\Page;
use Module\Acknowledgement\Internal\Entity\Version;
use Module\Acknowledgement\Internal\Refusal;
use Module\Acknowledgement\Internal\Repository\VersionRepository;
use Module\Acknowledgement\Tests\Stub\AudienceFilter;
use Module\Acknowledgement\Tests\Stub\PageSource;
use PHPUnit\Framework\Attributes\TestWith;

final class RefusalTest extends PageVersionTestCase
{
    private Page $page;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service(PageSource::class)->publish(['en' => ['A']]);
        $this->page = $this->watched();
        $this->member = $this->member('Member');
        $this->client->setServerParameter('HTTP_ACCEPT', 'text/html');
    }

    public function testAcceptingAfterAllLiftsTheRestriction(): void
    {
        // Arrange
        $version = $this->mandatory(['en' => ['A']]);
        $this->declined($version);
        $this->client->loginUser($this->member);
        $accept = $this->client->request('GET', '/en/review/page-version/' . $version->getId())->filter('a[href$="/acknowledge"]');

        // Act
        $this->client->request('POST', (string) $accept->attr('href'), ['_token' => $accept->attr('data-csrf-token')]);

        // Assert
        self::assertResponseRedirects('/en/');
        self::assertFalse($this->isRestricted());
        self::assertSame(Outcome::Acknowledged, $this->service(Answers::class)->find($version, $this->member)?->getOutcome());
        $this->client->request('GET', '/en/profile/review');
        self::assertResponseIsSuccessful();
    }

    public function testDecliningRestrictsUntilTheMemberAccepts(): void
    {
        // Act
        $version = $this->mandatory(['en' => ['A']]);
        $this->declined($version);

        // Assert
        $restrictions = $this->service(Refusal::class)->getRestrictions($this->member);
        self::assertCount(1, $restrictions);
        self::assertTrue($restrictions[0]->isInForce);
        self::assertStringEndsWith('/review/page-version/' . $version->getId(), (string) $restrictions[0]->resolveUrl);
    }

    public function testAPendingAnswerRestrictsNobody(): void
    {
        // Act
        $this->mandatory(['en' => ['A']]);

        // Assert
        self::assertFalse($this->isRestricted());
    }

    public function testDecliningAnOptionalVersionRestrictsNobody(): void
    {
        // Act
        $this->declined($this->approve($this->page, ['en' => ['A']], consentRequired: true));

        // Assert
        self::assertFalse($this->isRestricted());
    }

    public function testANewerMandatoryVersionIsTheOneToAcceptEvenWhenOnlyAnotherLocaleChanged(): void
    {
        // Arrange
        $this->declined($this->mandatory(['en' => ['A'], 'de' => ['Eins']]));
        $newer = $this->mandatory(['en' => ['A'], 'de' => ['Zwei']]);
        $answers = $this->service(Answers::class);

        // Act
        $before = $this->isRestricted();
        $answers->answer((int) $newer->getId(), $this->member, Outcome::Acknowledged);

        // Assert
        self::assertTrue($before);
        self::assertFalse($this->isRestricted());
    }

    public function testANewerOptionalVersionLiftsTheRestriction(): void
    {
        // Arrange
        $this->declined($this->mandatory(['en' => ['A']]));

        // Act
        $this->approve($this->page, ['en' => ['B']], consentRequired: true);

        // Assert
        self::assertFalse($this->isRestricted());
    }

    public function testARemovedPageLiftsTheRestriction(): void
    {
        // Arrange
        $this->declined($this->mandatory(['en' => ['A']]));

        // Act
        $this->service(PageSource::class)->pages = [];

        // Assert
        self::assertFalse($this->isRestricted());
    }

    public function testAMemberThePageNoLongerConcernsIsNotRestricted(): void
    {
        // Arrange
        $this->declined($this->mandatory(['en' => ['A']]));

        // Act
        $this->service(AudienceFilter::class)->allowed = [];

        // Assert
        self::assertFalse($this->isRestricted());
    }

    #[TestWith([true, true])]
    #[TestWith([false, false])]
    public function testOnlyAVersionThatAsksCanBeMandatory(bool $consent, bool $expected): void
    {
        // Arrange
        $this->client->loginUser($this->admin);
        $form = $this->client
            ->request('GET', self::BASE . '/' . $this->page->getId())
            ->filter('form[action$="/approve"]')
            ->form();
        $values = ['mandatory' => '1'] + ($consent ? ['consent_required' => '1'] : []);

        // Act
        $this->client->submit($form, $values);

        // Assert
        self::assertSame($expected, $this->service(VersionRepository::class)->findNewest($this->page)?->isMandatory());
    }

    public function testATextDeclinedAsOptionalIsAskedAgainOnceItIsMandatory(): void
    {
        // Arrange
        $this->declined($this->approve($this->page, ['en' => ['B'], 'de' => ['1']], consentRequired: true));

        // Act
        $repeated = $this->mandatory(['en' => ['B'], 'de' => ['2']]);

        // Assert
        self::assertFalse($this->isRestricted());
        self::assertSame([$repeated->getNumber()], $this->waitingNumbers());
        $this->declined($repeated);
        self::assertTrue($this->isRestricted());
    }

    public function testAnotherLocalesChangeDoesNotLiftTheRestriction(): void
    {
        // Arrange
        $this->declined($this->mandatory(['en' => ['A'], 'de' => ['1']]));

        // Act
        $this->approve($this->page, ['en' => ['A'], 'de' => ['2']], consentRequired: true);

        // Assert
        self::assertTrue($this->isRestricted());
        self::assertSame([], $this->waitingNumbers());
    }

    public function testANewMandatoryTextIsAskedBeforeItRestrictsAnybody(): void
    {
        // Arrange
        $this->declined($this->mandatory(['en' => ['A']]));

        // Act
        $newer = $this->mandatory(['en' => ['B']]);

        // Assert
        self::assertFalse($this->isRestricted());
        self::assertSame([$newer->getNumber()], $this->waitingNumbers());
    }

    public function testChangingTheAccountLocaleDoesNotLiftTheRestriction(): void
    {
        // Arrange
        $this->declined($this->mandatory(['en' => ['A'], 'de' => ['1']]));

        // Act
        $this->member->setLocale('de');
        $this->em()->flush();

        // Assert
        self::assertTrue($this->isRestricted());
    }

    public function testAnUnpublishedPageNeitherAsksNorRestricts(): void
    {
        // Arrange
        $silent = $this->member('Silent');
        $this->declined($this->mandatory(['en' => ['A']]));

        // Act
        $this->service(PageSource::class)->isPublished = false;

        // Assert
        self::assertFalse($this->isRestricted());
        self::assertSame([], $this->service(AcknowledgementsInterface::class)->waitingFor((int) $silent->getId()));
    }

    public function testAPageThatConcernsOnlySomeMembersCannotBeMandatory(): void
    {
        // Arrange
        $this->service(AudienceFilter::class)->allowed = [(int) $this->member->getId()];
        $this->client->loginUser($this->admin);

        // Act
        $crawler = $this->client->request('GET', self::BASE . '/' . $this->page->getId());
        $version = $this->mandatory(['en' => ['A']]);

        // Assert
        self::assertCount(0, $crawler->filter('input[name="mandatory"]'));
        self::assertFalse($version->isMandatory());
    }

    public function testAnAdminIsNotWarnedAboutARestriction(): void
    {
        // Arrange
        $this->admin->setCreatedAt(new DateTimeImmutable('-1 month'));
        $this->em()->flush();
        $version = $this->mandatory(['en' => ['A']]);
        $this->client->loginUser($this->admin);

        // Act
        $crawler = $this->client->request('GET', '/en/review/page-version/' . $version->getId());

        // Assert
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('#page-version-decline'));
        self::assertCount(1, $crawler->filter('a[href$="/decline"]'));
    }

    public function testDecliningAMandatoryVersionIsConfirmedFirst(): void
    {
        // Arrange
        $version = $this->mandatory(['en' => ['A']]);
        $this->client->loginUser($this->member);

        // Act
        $crawler = $this->client->request('GET', '/en/review/page-version/' . $version->getId());

        // Assert
        self::assertCount(1, $crawler->filter('button[data-confirm-open="page-version-decline"]'));
        self::assertCount(1, $crawler->filter('#page-version-decline a[href$="/decline"]'));
        self::assertCount(1, $crawler->filter('a[href$="/decline"]'));
    }

    /**
     * @param array<string, list<string>> $texts
     */
    private function mandatory(array $texts): Version
    {
        return $this->approve($this->page, $texts, consentRequired: true, mandatory: true);
    }

    private function declined(Version $version): void
    {
        $this->service(Answers::class)->answer((int) $version->getId(), $this->member, Outcome::Declined);
    }

    /**
     * @return list<int>
     */
    private function waitingNumbers(): array
    {
        return array_column($this->service(AcknowledgementsInterface::class)->waitingFor((int) $this->member->getId()), 'number');
    }

    private function isRestricted(): bool
    {
        return $this->service(Refusal::class)->getRestrictions($this->member) !== [];
    }
}
