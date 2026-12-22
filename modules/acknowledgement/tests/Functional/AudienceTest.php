<?php declare(strict_types=1);

namespace Module\Acknowledgement\Tests\Functional;

use App\Entity\User;
use App\Enum\EntityAction;
use Module\Acknowledgement\Contract\AcknowledgementsInterface;
use Module\Acknowledgement\Contract\Outcome;
use Module\Acknowledgement\Internal\Answers;
use Module\Acknowledgement\Internal\Entity\Page;
use Module\Acknowledgement\Internal\EntityActionHandler;
use Module\Acknowledgement\Internal\Repository\RecordRepository;
use Module\Acknowledgement\Tests\Stub\AudienceFilter;
use Module\Acknowledgement\Tests\Stub\PageSource;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class AudienceTest extends PageVersionTestCase
{
    private Page $page;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service(PageSource::class)->publish(['en' => ['A'], 'de' => ['A']]);
        $this->page = $this->watched();
    }

    public function testAVersionWithoutConsentAsksNobody(): void
    {
        // Arrange
        $member = $this->member('Member');

        // Act
        $this->approve($this->page, ['en' => ['A']]);

        // Assert
        self::assertSame([], $this->waitingNumbers($member));
    }

    public function testAMemberWhoRegisteredAfterTheApprovalIsNotAsked(): void
    {
        // Arrange
        $before = $this->member('Before');
        $after = $this->member('After', registeredAt: '+1 hour');

        // Act
        $this->approve($this->page, ['en' => ['A']], consentRequired: true);

        // Assert
        self::assertSame([1], $this->waitingNumbers($before));
        self::assertSame([], $this->waitingNumbers($after));
    }

    public function testAMemberWhoAnsweredTheSameTextIsNotAskedAgain(): void
    {
        // Arrange
        $reader = $this->member('Reader');
        $silent = $this->member('Silent');
        $first = $this->approve($this->page, ['en' => ['A'], 'de' => ['A']], consentRequired: true);
        $this->service(Answers::class)->answer((int) $first->getId(), $reader, Outcome::Acknowledged);

        // Act
        $this->approve($this->page, ['en' => ['A'], 'de' => ['A geändert']], consentRequired: true);

        // Assert
        self::assertSame([], $this->waitingNumbers($reader));
        self::assertSame([2], $this->waitingNumbers($silent), 'the first question is still open, so the newest version asks it');
    }

    public function testAChangeInAnotherLocaleAsksNobodyOfThisOne(): void
    {
        // Arrange
        $english = $this->member('English');
        $german = $this->member('German', 'de');
        $this->approve($this->page, ['en' => ['A'], 'de' => ['A']]);

        // Act
        $this->approve($this->page, ['en' => ['A'], 'de' => ['A geändert']], consentRequired: true);

        // Assert
        self::assertSame([], $this->waitingNumbers($english));
        self::assertSame([2], $this->waitingNumbers($german));
    }

    public function testALocaleThatWasNeverAskedStaysOutOfFurtherVersions(): void
    {
        // Arrange
        $english = $this->member('English');
        $german = $this->member('German', 'de');
        $this->approve($this->page, ['en' => ['A'], 'de' => ['A']]);
        $this->approve($this->page, ['en' => ['A changed'], 'de' => ['A']], consentRequired: true);

        // Act
        $this->approve($this->page, ['en' => ['A changed again'], 'de' => ['A']], consentRequired: true);

        // Assert
        self::assertSame([3], $this->waitingNumbers($english));
        self::assertSame([], $this->waitingNumbers($german));
    }

    public function testATextApprovedWithoutConsentIsNotAskedByALaterVersion(): void
    {
        // Arrange
        $german = $this->member('German', 'de');
        $first = $this->approve($this->page, ['en' => ['A'], 'de' => ['A']], consentRequired: true);
        $this->service(Answers::class)->answer((int) $first->getId(), $german, Outcome::Acknowledged);
        $this->approve($this->page, ['en' => ['A'], 'de' => ['A, spelling fixed']]);

        // Act
        $this->approve($this->page, ['en' => ['A changed'], 'de' => ['A, spelling fixed']], consentRequired: true);

        // Assert
        self::assertSame([], $this->waitingNumbers($german));
    }

    public function testAMemberWhoseLocaleThePageLacksIsAskedInEnglish(): void
    {
        // Arrange
        $french = $this->member('French', 'fr');
        $version = $this->approve($this->page, ['en' => ['A'], 'de' => ['A']], consentRequired: true);

        // Act
        $this->service(Answers::class)->answer((int) $version->getId(), $french, Outcome::Acknowledged);

        // Assert
        self::assertSame('en', $this->service(Answers::class)->find($version, $french)?->getLocale());
    }

    public function testANewerVersionSupersedesTheOpenOne(): void
    {
        // Arrange
        $member = $this->member('Member');
        $first = $this->approve($this->page, ['en' => ['A']], consentRequired: true);

        // Act
        $this->approve($this->page, ['en' => ['A changed']], consentRequired: true);

        // Assert
        self::assertSame([2], $this->waitingNumbers($member));
        $this->expectException(AccessDeniedException::class);
        $this->service(Answers::class)->answer((int) $first->getId(), $member, Outcome::Acknowledged);
    }

    public function testAFilterNarrowsTheAudience(): void
    {
        // Arrange
        $kept = $this->member('Kept');
        $dropped = $this->member('Dropped');
        $this->service(AudienceFilter::class)->allowed = [(int) $kept->getId()];

        // Act
        $this->approve($this->page, ['en' => ['A']], consentRequired: true);

        // Assert
        self::assertSame([1], $this->waitingNumbers($kept));
        self::assertSame([], $this->waitingNumbers($dropped));
    }

    public function testARemovedPageStopsAsking(): void
    {
        // Arrange
        $member = $this->member('Member');
        $this->approve($this->page, ['en' => ['A']], consentRequired: true);

        // Act
        $this->service(PageSource::class)->pages = [];

        // Assert
        self::assertSame([], $this->waitingNumbers($member));
    }

    public function testOnlyAWatchedPageHasAnIdInTheAdminArea(): void
    {
        // Act
        $acknowledgements = $this->service(AcknowledgementsInterface::class);

        // Assert
        self::assertSame($this->page->getId(), $acknowledgements->watchedId(PageSource::PAGE));
        self::assertNull($acknowledgements->watchedId(PageSource::PAGE + 1));
    }

    public function testAnsweringTwiceKeepsTheFirstAnswer(): void
    {
        // Arrange
        $member = $this->member('Member');
        $version = $this->approve($this->page, ['en' => ['A']], consentRequired: true);
        $answers = $this->service(Answers::class);
        $answers->answer((int) $version->getId(), $member, Outcome::Declined);

        // Act
        $isRecorded = $answers->answer((int) $version->getId(), $member, Outcome::Acknowledged);

        // Assert
        self::assertFalse($isRecorded);
        $answer = $this->service(AcknowledgementsInterface::class)->latestAnswer((int) $member->getId(), PageSource::PAGE);
        self::assertSame(Outcome::Declined, $answer?->outcome);
        self::assertSame(1, $answer->versionNumber);
        self::assertSame([], $this->waitingNumbers($member));
    }

    public function testForgettingAPageRemovesItsVersionsAndAnswers(): void
    {
        // Arrange
        $member = $this->member('Member');
        $version = $this->approve($this->page, ['en' => ['A']], consentRequired: true);
        $this->service(Answers::class)->answer((int) $version->getId(), $member, Outcome::Acknowledged);
        $acknowledgements = $this->service(AcknowledgementsInterface::class);

        // Act
        $acknowledgements->forget(PageSource::PAGE);
        $this->em()->clear();

        // Assert
        self::assertNull($acknowledgements->watchedId(PageSource::PAGE));
        self::assertNull($acknowledgements->latestAnswer((int) $member->getId(), PageSource::PAGE));
        self::assertSame([], $this->service(RecordRepository::class)->findAll());
    }

    public function testErasingAMemberRemovesTheirAnswers(): void
    {
        // Arrange
        $member = $this->member('Member');
        $version = $this->approve($this->page, ['en' => ['A']], consentRequired: true);
        $this->service(Answers::class)->answer((int) $version->getId(), $member, Outcome::Acknowledged);

        // Act
        $this->service(EntityActionHandler::class)->onEntityAction(EntityAction::EraseUser, (int) $member->getId());
        $this->em()->clear();

        // Assert
        self::assertNull($this->service(AcknowledgementsInterface::class)->latestAnswer((int) $member->getId(), PageSource::PAGE));
    }

    /**
     * @return list<int>
     */
    private function waitingNumbers(User $user): array
    {
        return array_column($this->service(AcknowledgementsInterface::class)->waitingFor((int) $user->getId()), 'number');
    }
}
