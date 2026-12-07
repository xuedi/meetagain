<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Service;

use App\Activity\ActivityService;
use App\Entity\Event;
use App\Entity\User;
use App\Filter\Event\EventFilterService;
use App\Repository\EventRepository;
use App\Service\Config\LanguageService;
use App\Service\Security\ContentSanitizer;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Emails\MotionAdmitted;
use Plugin\Association\Emails\MotionReceived;
use Plugin\Association\Emails\MotionRefused;
use Plugin\Association\Entity\AgendaItem;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\Convocation;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Motion;
use Plugin\Association\Entity\MotionChannel;
use Plugin\Association\Entity\MotionKind;
use Plugin\Association\Entity\MotionState;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Jurisdiction\NoticeCalendar;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Jurisdiction\Representation;
use Plugin\Association\Jurisdiction\Rulebook\German;
use Plugin\Association\Jurisdiction\VoteArithmetic;
use Plugin\Association\Repository\AssemblyRepository;
use Plugin\Association\Repository\MotionRepository;
use Plugin\Association\Service\AssemblyService;
use Plugin\Association\Service\BylawsService;
use Plugin\Association\Service\MotionService;
use ReflectionProperty;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\Translation\TranslatableMessage;

class MotionServiceTest extends TestCase
{
    private const string MEETING = '2026-04-30 19:00';
    private const string BEFORE_DEADLINE = '2026-04-22 21:00';
    private const string AFTER_DEADLINE = '2026-04-23 08:00';

    private Organization $organization;

    protected function setUp(): void
    {
        $this->organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $this->organization->setJurisdiction(German::JURISDICTION);
    }

    /** @return iterable<string, array{string, bool, bool, bool, bool}> */
    public static function targetProvider(): iterable
    {
        yield 'on the last day of receipt it is timely for the convened assembly' => [self::BEFORE_DEADLINE, false, true, true, false];
        yield 'after the deadline it waits in the inbox' => [self::AFTER_DEADLINE, false, true, false, false];
        yield 'after the deadline an urgency motion stays with the assembly' => [self::AFTER_DEADLINE, true, true, true, true];
        yield 'an urgency motion the bylaws do not provide for waits in the inbox' => [self::AFTER_DEADLINE, true, false, false, false];
    }

    #[DataProvider('targetProvider')]
    public function testAMemberMotionGoesToTheAssemblyItCanStillReach(string $now, bool $urgent, bool $urgentAllowed, bool $forAssembly, bool $isUrgent): void
    {
        // Arrange
        $assembly = $this->convened();
        $service = $this->service($now, $this->parameters(urgentAllowed: $urgentAllowed), next: $assembly);

        // Act
        $motion = $service->submit($this->member(), new User(), MotionKind::Ordinary, 'Samstagstraining', 'Die Versammlung beschließt ...', null, $urgent);

        // Assert
        static::assertInstanceOf(Motion::class, $motion);
        static::assertSame([$forAssembly, $isUrgent, MotionState::Received], [$motion->getAssembly() === $assembly, $motion->isUrgent(), $motion->getState()]);
    }

    public function testWithoutAConvenedAssemblyAheadAMotionWaitsInTheInbox(): void
    {
        // Arrange
        $service = $this->service(self::BEFORE_DEADLINE);

        // Act
        $motion = $service->submit($this->member(), new User(), MotionKind::BylawsAmendment, 'Satzung', 'Paragraph 5 erhält folgende Fassung ...', null, false);

        // Assert
        static::assertInstanceOf(Motion::class, $motion);
        static::assertNull($motion->getAssembly());
    }

    public function testBylawsWithoutAMotionDeadlineCloseTheMembersForm(): void
    {
        // Arrange
        $service = $this->service(self::BEFORE_DEADLINE, $this->parameters(deadline: null), next: $this->convened());

        // Act
        $result = $service->submit($this->member(), new User(), MotionKind::Ordinary, 'Titel', 'Wortlaut', null, false);

        // Assert
        static::assertSame('association_motions.refusal_closed', $this->message($result));
    }

    public function testAFundamentalMotionIsNeverUrgent(): void
    {
        // Arrange
        $service = $this->service(self::AFTER_DEADLINE, next: $this->convened());

        // Act
        $result = $service->submit($this->member(), new User(), MotionKind::Dissolution, 'Auflösung', 'Der Verein wird aufgelöst.', null, true);

        // Assert
        static::assertSame('association_motions.refusal_fundamental_urgent', $this->message($result));
    }

    public function testNumbersContinueTheAssociationsSequence(): void
    {
        // Arrange
        $motions = $this->createStub(MotionRepository::class);
        $motions->method('findHighestNumber')->willReturn(4);
        $service = $this->service(self::BEFORE_DEADLINE, motions: $motions);

        // Act
        $motion = $service->submit($this->member(), new User(), MotionKind::Ordinary, 'Titel', 'Wortlaut', null, false);

        // Assert
        static::assertInstanceOf(Motion::class, $motion);
        static::assertSame(5, $motion->getNumber());
    }

    public function testARoomMotionRecordedByTheBoardIsUrgentByNature(): void
    {
        // Arrange
        $assembly = $this->convened();
        $service = $this->service('2026-04-30 19:40');

        // Act
        $motion = $service->record(
            $this->member(),
            new User(),
            $assembly,
            MotionKind::Ordinary,
            MotionChannel::Meeting,
            new DateTimeImmutable('2026-04-30'),
            'Matten',
            'Wortlaut',
            null,
            false,
        );

        // Assert
        static::assertInstanceOf(Motion::class, $motion);
        static::assertSame([true, '2026-04-30 19:40'], [$motion->isUrgent(), $motion->getReceivedAt()->format('Y-m-d H:i')]);
    }

    public function testAMotionAdmittedBeforeDispatchJoinsTheInvitationsAgenda(): void
    {
        // Arrange
        $assembly = $this->draft();
        $motion = $this->motion($assembly, '2026-04-25 10:00');
        $service = $this->service('2026-04-26 10:00');

        // Act
        $refusal = $service->admit($motion, $assembly, new User());

        // Assert
        static::assertNull($refusal);
        $item = $motion->getAgendaItem();
        static::assertInstanceOf(AgendaItem::class, $item);
        static::assertSame([MotionState::Admitted, 2, false, $motion], [$motion->getState(), $item->getPosition(), $item->isSupplement(), $item->getMotion()]);
    }

    /** @return iterable<string, array{string, MotionKind, bool, ?string}> */
    public static function supplementProvider(): iterable
    {
        yield 'a timely motion becomes a supplement' => ['2026-04-20 10:00', MotionKind::Ordinary, false, null];
        yield 'a late motion is refused' => ['2026-04-25 10:00', MotionKind::Ordinary, false, 'association_admin_motions.refusal_late'];
        yield 'a late urgency motion the assembly admitted becomes a supplement' => ['2026-04-30 19:40', MotionKind::Ordinary, true, null];
        yield 'a fundamental motion must be in the invitation' => [
            '2026-04-20 10:00',
            MotionKind::BylawsAmendment,
            false,
            'association_admin_motions.refusal_fundamental',
        ];
    }

    #[DataProvider('supplementProvider')]
    public function testAfterDispatchOnlyASupplementCanJoin(string $receivedAt, MotionKind $kind, bool $urgent, ?string $expected): void
    {
        // Arrange
        $assembly = $this->convened();
        $motion = $this->motion($assembly, $receivedAt, $kind, $urgent);
        $service = $this->service('2026-04-30 19:45');

        // Act
        $refusal = $service->admit($motion, $assembly, new User());

        // Assert
        static::assertSame($expected, $refusal?->getMessage());
        if ($expected === null) {
            static::assertTrue($motion->getAgendaItem()?->isSupplement());
        }
    }

    public function testARefusalNeedsAReason(): void
    {
        // Arrange
        $motion = $this->motion($this->convened(), '2026-04-25 10:00');
        $service = $this->service('2026-04-26 10:00');

        // Act
        $refusal = $service->refuse($motion, '   ', new User());
        $refused = $service->refuse($motion, 'Nach Ablauf der Antragsfrist eingegangen.', new User());

        // Assert
        static::assertSame('association_admin_motions.refusal_reason_missing', $refusal?->getMessage());
        static::assertNull($refused);
        static::assertSame([MotionState::Refused, 'Nach Ablauf der Antragsfrist eingegangen.'], [$motion->getState(), $motion->getRefusalReason()]);
    }

    public function testCarryingMovesAReceivedMotionToTheInbox(): void
    {
        // Arrange
        $motion = $this->motion($this->convened(), '2026-04-25 10:00');
        $service = $this->service('2026-04-26 10:00');

        // Act
        $carried = $service->carry($motion, new User());

        // Assert
        static::assertTrue($carried);
        static::assertNull($motion->getAssembly());
    }

    public function testWithdrawingAnAdmittedMotionBeforeDispatchRemovesItsAgendaItem(): void
    {
        // Arrange
        $assembly = $this->draft();
        $motion = $this->motion($assembly, '2026-04-20 10:00');
        $item = new AgendaItem($assembly, 2, 'Samstagstraining', null);
        $assembly->addAgendaItem($item);
        $motion->admit($assembly, $item, null, new DateTimeImmutable('2026-04-21'));
        $assemblies = $this->createMock(AssemblyService::class);
        $assemblies->expects($this->once())->method('detachAgendaItem')->with($assembly, $item);
        $service = $this->service('2026-04-22 10:00', assemblies: $assemblies);

        // Act
        $withdrawn = $service->withdraw($motion, new User());

        // Assert
        static::assertTrue($withdrawn);
        static::assertSame(MotionState::Withdrawn, $motion->getState());
    }

    public function testWithdrawingAfterDispatchKeepsTheItemAndMarksItWithdrawn(): void
    {
        // Arrange
        $assembly = $this->convened();
        $motion = $this->motion($assembly, '2026-04-20 10:00');
        $motion->admit($assembly, $assembly->appendSupplement('Samstagstraining', null), null, new DateTimeImmutable('2026-04-21'));
        $assemblies = $this->createMock(AssemblyService::class);
        $assemblies->expects($this->never())->method('detachAgendaItem');
        $service = $this->service('2026-04-29 10:00', assemblies: $assemblies);

        // Act
        $withdrawn = $service->withdraw($motion, new User());

        // Assert
        static::assertTrue($withdrawn);
        static::assertSame([MotionState::Withdrawn, $motion], [$motion->getState(), $motion->getAgendaItem()?->getMotion()]);
    }

    public function testAMotionCannotBeWithdrawnOnceTheMeetingHasStarted(): void
    {
        // Arrange
        $motion = $this->motion($this->convened(), '2026-04-20 10:00');
        $service = $this->service('2026-04-30 19:05');

        // Act
        $withdrawn = $service->withdraw($motion, new User());

        // Assert
        static::assertFalse($withdrawn);
        static::assertSame(MotionState::Received, $motion->getState());
    }

    public function testCancellingAnAssemblyReturnsItsOpenMotionsToTheInbox(): void
    {
        // Arrange
        $assembly = $this->convened();
        $admitted = $this->motion($assembly, '2026-04-20 10:00');
        $admitted->admit($assembly, $assembly->appendSupplement('Samstagstraining', null), null, new DateTimeImmutable('2026-04-21'));
        $refused = $this->motion($assembly, '2026-04-25 10:00');
        $refused->refuse('Zu spät.', null, new DateTimeImmutable('2026-04-26'));
        $motions = $this->createStub(MotionRepository::class);
        $motions->method('findForAssembly')->willReturn([$admitted, $refused]);
        $config = new HtmlSanitizerConfig()->allowSafeElements();
        $service = new AssemblyService(
            $this->createStub(AssemblyRepository::class),
            $motions,
            $this->createStub(EventRepository::class),
            new EventFilterService([], []),
            $this->createStub(LanguageService::class),
            new ContentSanitizer(new HtmlSanitizer($config), new HtmlSanitizer($config)),
            $this->createStub(ActivityService::class),
            $this->createStub(EntityManagerInterface::class),
            new MockClock(new DateTimeImmutable('2026-04-28')),
        );

        // Act
        $service->releaseMotions($assembly, null);

        // Assert
        static::assertSame([MotionState::Received, null, null], [$admitted->getState(), $admitted->getAssembly(), $admitted->getAgendaItem()]);
        static::assertSame([MotionState::Refused, $assembly], [$refused->getState(), $refused->getAssembly()]);
    }

    private function service(
        string $now,
        ?Parameters $parameters = null,
        ?Assembly $next = null,
        ?MotionRepository $motions = null,
        ?AssemblyService $assemblies = null,
    ): MotionService {
        $bylaws = $this->createStub(BylawsService::class);
        $bylaws->method('parametersInForceOn')->willReturn($parameters ?? $this->parameters());
        $bylaws->method('rulebook')->willReturn(new German(new NoticeCalendar(), new VoteArithmetic()));
        if ($assemblies === null) {
            $assemblies = $this->createStub(AssemblyService::class);
            $assemblies->method('nextConvened')->willReturn($next);
        }
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')->willReturnCallback(static fn(callable $work): mixed => $work());
        $config = new HtmlSanitizerConfig()->allowSafeElements();

        return new MotionService(
            $motions ?? $this->createStub(MotionRepository::class),
            $assemblies,
            $bylaws,
            new ContentSanitizer(new HtmlSanitizer($config), new HtmlSanitizer($config)),
            $this->createStub(MotionReceived::class),
            $this->createStub(MotionAdmitted::class),
            $this->createStub(MotionRefused::class),
            $this->createStub(ActivityService::class),
            $entityManager,
            new MockClock(new DateTimeImmutable($now)),
        );
    }

    private function parameters(?int $deadline = 7, bool $urgentAllowed = true): Parameters
    {
        return new Parameters(0, false, 1, 1, Representation::Majority, 2, false, 14, motionDeadlineDays: $deadline, urgentMotionsAllowed: $urgentAllowed);
    }

    private function draft(): Assembly
    {
        $event = new Event();
        $event->setStart(new DateTimeImmutable(self::MEETING));
        $assembly = new Assembly($this->organization, 'de', new DateTimeImmutable('2026-03-01'));
        $assembly->setEvent($event);
        $assembly->setTitle('Jahreshauptversammlung');
        $assembly->addAgendaItem(new AgendaItem($assembly, 1, 'Bericht des Vorstands', null));

        return $assembly;
    }

    private function convened(): Assembly
    {
        $assembly = $this->draft();
        $assembly->convene(new Convocation(
            assembly: $assembly,
            body: '<h2>Einladung</h2>',
            locale: 'de',
            meetingStartsAt: new DateTimeImmutable(self::MEETING),
            noticeDays: 14,
            bylawsLabel: null,
            jurisdiction: German::JURISDICTION,
            rulebookVersion: German::VERSION,
            dispatchedBy: null,
            dispatcherName: 'Franklin Mays',
            dispatcherOffice: null,
            dispatchedAt: new DateTimeImmutable('2026-04-10 18:00'),
        ));

        return $assembly;
    }

    private function motion(Assembly $assembly, string $receivedAt, MotionKind $kind = MotionKind::Ordinary, bool $urgent = false): Motion
    {
        return new Motion(
            $this->member(),
            $assembly,
            1,
            $kind,
            MotionChannel::Letter,
            $urgent,
            'Samstagstraining',
            'Wortlaut',
            null,
            new DateTimeImmutable($receivedAt),
            null,
        );
    }

    private function member(): Member
    {
        $member = new Member($this->organization, 87, new DateTimeImmutable('2020-01-01'));
        new ReflectionProperty(Member::class, 'id')->setValue($member, 87);
        $member->setFirstName('Bailey');
        $member->setLastName('Richards');

        return $member;
    }

    private function message(Motion|TranslatableMessage $result): ?string
    {
        return $result instanceof TranslatableMessage ? $result->getMessage() : null;
    }
}
