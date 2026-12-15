<?php declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Entity\EventTranslation;
use App\EntityActionDispatcher;
use App\Enum\EntityAction;
use App\Enum\EventInterval;
use App\Enum\EventStatus;
use App\Enum\RealignmentOutcome;
use App\Repository\EventRepository;
use App\Repository\EventSeriesRepository;
use App\Repository\RsvpGuestRepository;
use App\Service\Event\OccurrenceCalculator;
use App\Service\Event\RecurrenceResolver;
use App\Service\Event\RecurringService;
use App\ValueObject\RealignmentItem;
use App\ValueObject\RealignmentPlan;
use App\ValueObject\ScheduleChange;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Module\Task\Contract\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\Unit\Stubs\EventSeriesStub;
use Tests\Unit\Stubs\EventStub;
use Tests\Unit\Stubs\UserStub;

class RecurringServiceTest extends TestCase
{
    private const string NOW = '2026-06-15 12:00:00'; // a Monday, so weekday maths in the fixtures is readable

    private function makeSeries(int $id, ?EventInterval $rule, ?string $ruleSpec = null): EventSeriesStub
    {
        $series = new EventSeriesStub();
        $series->setId($id);
        $series->setName('Test Series');
        $series->setRule($rule);
        $series->setRuleSpec($ruleSpec);

        return $series;
    }

    private function makeEvent(int $id, EventStatus $status = EventStatus::Published): EventStub
    {
        $event = new EventStub();
        $event->setId($id);
        $event->setStart(new DateTimeImmutable('2025-06-01 19:00'));
        $event->setStatus($status);

        return $event;
    }

    private function createService(
        EventRepository $repo,
        EntityManagerInterface $em,
        ?EventSeriesRepository $seriesRepo = null,
        string $now = self::NOW,
        ?EntityActionDispatcher $dispatcher = null,
    ): RecurringService {
        return new RecurringService(
            repo: $repo,
            seriesRepo: $seriesRepo ?? $this->createStub(EventSeriesRepository::class),
            rsvpGuestRepo: $this->createStub(RsvpGuestRepository::class),
            em: $em,
            entityActionDispatcher: $dispatcher ?? $this->createStub(EntityActionDispatcher::class),
            recurrenceResolver: new RecurrenceResolver(),
            calculator: new OccurrenceCalculator(),
            clock: new MockClock(new DateTimeImmutable($now)),
        );
    }

    public function testRunCronTaskReturnsOkResult(): void
    {
        // Arrange
        $seriesRepo = $this->createStub(EventSeriesRepository::class);
        $seriesRepo->method('findOpen')->willReturn([]);
        $service = $this->createService($this->createStub(EventRepository::class), $this->createStub(EntityManagerInterface::class), $seriesRepo);

        // Act
        $result = $service->run();

        // Assert
        static::assertSame(Status::ok, $result->status);
        static::assertSame('0 events extended', $result->message);
    }

    #[DataProvider('updateRecurringEventsReturnsZeroProvider')]
    public function testUpdateRecurringEventsReturnsZero(EventStub $event): void
    {
        // Arrange
        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([]);

        $em = $this->createStub(EntityManagerInterface::class);
        $service = $this->createService($repo, $em);

        // Act
        $result = $service->updateRecurringEvents($event);

        // Assert
        static::assertSame(0, $result);
    }

    public static function updateRecurringEventsReturnsZeroProvider(): iterable
    {
        $noSeries = new EventStub();
        $noSeries->setId(1);
        $noSeries->setStart(new DateTimeImmutable('2025-06-01 19:00'));
        yield 'event without a series → returns 0' => [
            'event' => $noSeries,
        ];

        $memberWithoutFollowUps = new EventStub();
        $memberWithoutFollowUps->setId(2);
        $memberWithoutFollowUps->setStart(new DateTimeImmutable('2025-06-01 19:00'));
        $memberWithoutFollowUps->setSeries(
            new EventSeriesStub()
                ->setId(9)
                ->setRule(EventInterval::Weekly),
        );
        yield 'series member with zero follow-ups → returns 0' => [
            'event' => $memberWithoutFollowUps,
        ];
    }

    public function testUpdateRecurringEventsMemberWithTwoUnlockedFollowUpsReturnsTwo(): void
    {
        // Arrange
        $anchor = $this->makeEvent(1);
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));

        $child1 = $this->makeEvent(2);
        $child2 = $this->makeEvent(3);

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$child1, $child2]);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->exactly(2))->method('persist');
        $em->expects($this->once())->method('flush');

        $service = $this->createService($repo, $em);

        // Act
        $result = $service->updateRecurringEvents($anchor);

        // Assert
        static::assertSame(2, $result);
    }

    public function testUpdateRecurringEventsLockedFollowUpIsSkipped(): void
    {
        // Arrange
        $anchor = $this->makeEvent(1);
        $anchor->setSeries($this->makeSeries(9, EventInterval::Monthly));

        $lockedChild = $this->makeEvent(2, EventStatus::Locked);

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$lockedChild]);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('persist');
        $em->expects($this->once())->method('flush');

        $service = $this->createService($repo, $em);

        // Act
        $result = $service->updateRecurringEvents($anchor);

        // Assert
        static::assertSame(0, $result);
    }

    public function testUpdateRecurringEventsDispatchesAnUpdateForEachSyncedFollower(): void
    {
        // Arrange
        $anchor = $this->makeEvent(1);
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$anchor, $this->makeEvent(2, EventStatus::Locked), $this->makeEvent(3), $this->makeEvent(4)]);

        $dispatched = [];
        $dispatcher = $this->createMock(EntityActionDispatcher::class);
        $dispatcher
            ->expects($this->exactly(2))
            ->method('dispatch')
            ->willReturnCallback(static function (EntityAction $action, int $id) use (&$dispatched): void {
                $dispatched[] = [$action, $id];
            });

        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class), dispatcher: $dispatcher);

        // Act
        $service->updateRecurringEvents($anchor);

        // Assert
        static::assertSame(
            [
                [EntityAction::UpdateEvent, 3],
                [EntityAction::UpdateEvent, 4],
            ],
            $dispatched,
        );
    }

    public function testUpdateRecurringEventsMixedFollowUpsSkipsLockedReturnsTwoUpdated(): void
    {
        // Arrange
        $anchor = $this->makeEvent(1);
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));

        $lockedChild = $this->makeEvent(2, EventStatus::Locked);
        $unlocked1 = $this->makeEvent(3);
        $unlocked2 = $this->makeEvent(4);

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$lockedChild, $unlocked1, $unlocked2]);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->exactly(2))->method('persist');
        $em->expects($this->once())->method('flush');

        $service = $this->createService($repo, $em);

        // Act
        $result = $service->updateRecurringEvents($anchor);

        // Assert
        static::assertSame(2, $result);
    }

    public function testUpdateRecurringEventsUsesSeriesIdForFollowUpLookup(): void
    {
        // Arrange
        $member = $this->makeEvent(10);
        $member->setSeries($this->makeSeries(42, EventInterval::Monthly));

        $followUp1 = $this->makeEvent(11);
        $followUp2 = $this->makeEvent(12);

        $repo = $this->createMock(EventRepository::class);
        $repo->expects($this->once())->method('findFollowUpEvents')->with(42, $member->getStart())->willReturn([$followUp1, $followUp2]);

        $em = $this->createStub(EntityManagerInterface::class);
        $service = $this->createService($repo, $em);

        // Act
        $result = $service->updateRecurringEvents($member);

        // Assert
        static::assertSame(2, $result);
    }

    public function testUpdateRecurringEventsExcludesTheAnchorItself(): void
    {
        // Arrange
        $anchor = $this->makeEvent(1);
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));

        $child = $this->makeEvent(2);

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$anchor, $child]);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('persist')->with($child);
        $em->expects($this->once())->method('flush');

        $service = $this->createService($repo, $em);

        // Act
        $result = $service->updateRecurringEvents($anchor);

        // Assert
        static::assertSame(1, $result);
    }

    public function testUpdateRecurringEventsPropagatesTranslationsToFollowUps(): void
    {
        // Arrange
        $anchor = $this->makeEvent(1);
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));

        $translation = new EventTranslation();
        $translation->setLanguage('en');
        $translation->setTitle('Anchor Title');
        $translation->setTeaser('Anchor Teaser');
        $translation->setMetaDescription('Anchor Snippet');
        $translation->setDescription('Anchor Description');
        $anchor->addTranslation($translation);

        // Arrange
        $child = $this->makeEvent(2);

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$child]);

        $em = $this->createStub(EntityManagerInterface::class);
        $service = $this->createService($repo, $em);

        // Act
        $service->updateRecurringEvents($anchor);

        // Assert
        $childTranslation = $child->findTranslation('en');
        static::assertNotNull($childTranslation);
        static::assertSame('Anchor Title', $childTranslation->getTitle());
        static::assertSame('Anchor Teaser', $childTranslation->getTeaser());
        static::assertSame('Anchor Snippet', $childTranslation->getMetaDescription());
        static::assertSame('Anchor Description', $childTranslation->getDescription());
    }

    public function testUpdateRecurringEventsCarriesTheOnlineLinkToFollowersButNotToALockedOne(): void
    {
        // Arrange
        $anchor = $this->makeEvent(1);
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));
        $anchor->setOnlineUrl('https://meet.example.org/new-room');
        $follower = $this->makeEvent(2);
        $follower->setOnlineUrl('https://meet.example.org/old-room');
        $locked = $this->makeEvent(3, EventStatus::Locked);
        $locked->setOnlineUrl('https://meet.example.org/old-room');

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$follower, $locked]);
        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        // Act
        $service->updateRecurringEvents($anchor);

        // Assert
        static::assertSame('https://meet.example.org/new-room', $follower->getOnlineUrl());
        static::assertSame('https://meet.example.org/old-room', $locked->getOnlineUrl());
    }

    public function testANewSeriesMemberCarriesTheOnlineLinkOfItsTemplate(): void
    {
        // Arrange
        $series = $this->makeSeries(9, EventInterval::Weekly);
        $template = $this->makeEvent(1);
        $template->setStart(new DateTimeImmutable('2026-06-08 19:00'));
        $template->setSeries($series);
        $template->setOnlineUrl('https://meet.example.org/weekly');

        $seriesRepo = $this->createStub(EventSeriesRepository::class);
        $seriesRepo->method('findOpen')->willReturn([$series]);
        $seriesRepo->method('find')->willReturn($series);
        $repo = $this->createStub(EventRepository::class);
        $repo->method('findNewestSeriesMember')->willReturn($template);

        $created = [];
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(static function (object $entity) use (&$created): void {
            $created[] = $entity;
        });
        $service = $this->createService($repo, $em, $seriesRepo);

        // Act
        $service->extentRecurringEvents();

        // Assert
        static::assertNotEmpty($created);
        foreach ($created as $event) {
            static::assertSame('https://meet.example.org/weekly', $event->getOnlineUrl());
        }
    }

    public function testANewSeriesMemberCarriesTheMetaDescriptionOfItsTemplate(): void
    {
        // Arrange
        $series = $this->makeSeries(9, EventInterval::Weekly);
        $template = $this->makeEvent(1);
        $template->setStart(new DateTimeImmutable('2026-06-08 19:00'));
        $template->setSeries($series);
        $template->addTranslation($this->makeTranslation('en', 'Go night', 'Teaser', 'Description')->setMetaDescription('Weekly Go games'));

        $seriesRepo = $this->createStub(EventSeriesRepository::class);
        $seriesRepo->method('findOpen')->willReturn([$series]);
        $seriesRepo->method('find')->willReturn($series);
        $repo = $this->createStub(EventRepository::class);
        $repo->method('findNewestSeriesMember')->willReturn($template);

        $created = [];
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(static function (object $entity) use (&$created): void {
            $created[] = $entity;
        });
        $service = $this->createService($repo, $em, $seriesRepo);

        // Act
        $service->extentRecurringEvents();

        // Assert
        $translations = array_values(array_filter($created, static fn(object $entity): bool => $entity instanceof EventTranslation));
        static::assertNotEmpty($translations);
        foreach ($translations as $translation) {
            static::assertSame('Weekly Go games', $translation->getMetaDescription());
        }
    }

    private function makeFutureEvent(int $id, string $start, ?string $stop = null, EventStatus $status = EventStatus::Published): EventStub
    {
        $event = new EventStub();
        $event->setId($id);
        $event->setStart(new DateTimeImmutable($start));
        $event->setStop($stop !== null ? new DateTimeImmutable($stop) : null);
        $event->setStatus($status);

        return $event;
    }

    private function makeWeeklyChange(): ScheduleChange
    {
        return new ScheduleChange(
            oldStart: new DateTimeImmutable('2030-01-02 19:00'),
            oldStop: new DateTimeImmutable('2030-01-02 22:00'),
            oldRule: EventInterval::Weekly,
            oldRuleSpec: null,
            newStart: new DateTimeImmutable('2030-01-12 20:00'),
            newStop: new DateTimeImmutable('2030-01-12 23:30'),
            newRule: EventInterval::Weekly,
            newRuleSpec: null,
        );
    }

    public function testPlanRealignmentWeeklyShiftMapsChildrenOntoNewPattern(): void
    {
        // Arrange
        $anchor = $this->makeFutureEvent(1, '2030-01-02 19:00', '2030-01-02 22:00');
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));

        $child1 = $this->makeFutureEvent(2, '2030-01-09 19:00', '2030-01-09 22:00');
        $child2 = $this->makeFutureEvent(3, '2030-01-16 19:00', '2030-01-16 22:00');

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$child1, $child2]);
        $repo->method('getRsvpCounts')->willReturn([2 => 3, 3 => 0]);
        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        // Act
        $plan = $service->planRealignment($anchor, $this->makeWeeklyChange());

        // Assert
        static::assertSame(9, $plan->seriesId);
        static::assertSame(EventInterval::Weekly, $plan->rule);
        static::assertCount(2, $plan->items);
        static::assertSame('2030-01-19 20:00', $plan->items[0]->newStart->format('Y-m-d H:i'));
        static::assertSame('2030-01-19 23:30', $plan->items[0]->newStop->format('Y-m-d H:i'));
        static::assertSame(3, $plan->items[0]->rsvpCount);
        static::assertSame(RealignmentOutcome::Moved, $plan->items[0]->outcome);
        static::assertSame('2030-01-26 20:00', $plan->items[1]->newStart->format('Y-m-d H:i'));
        static::assertSame(RealignmentOutcome::Moved, $plan->items[1]->outcome);
        static::assertSame(2, $plan->movedCount());
    }

    public function testPlanRealignmentRuleChangeToMonthlyMapsAllChildrenBeyondOldSpacing(): void
    {
        // Arrange
        $anchor = $this->makeFutureEvent(1, '2030-01-02 19:00');
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));

        $child1 = $this->makeFutureEvent(2, '2030-01-09 19:00');
        $child2 = $this->makeFutureEvent(3, '2030-01-16 19:00');

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$child1, $child2]);
        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        $change = new ScheduleChange(
            oldStart: new DateTimeImmutable('2030-01-02 19:00'),
            oldStop: null,
            oldRule: EventInterval::Weekly,
            oldRuleSpec: null,
            newStart: new DateTimeImmutable('2030-01-12 20:00'),
            newStop: null,
            newRule: EventInterval::Monthly,
            newRuleSpec: null,
        );

        // Act
        $plan = $service->planRealignment($anchor, $change);

        // Assert
        static::assertCount(2, $plan->items);
        static::assertSame('2030-02-12 20:00', $plan->items[0]->newStart->format('Y-m-d H:i'));
        static::assertNull($plan->items[0]->newStop);
        static::assertSame('2030-03-12 20:00', $plan->items[1]->newStart->format('Y-m-d H:i'));
    }

    public function testPlanRealignmentLockedChildKeepsDateAndDoesNotConsumeOccurrenceSlot(): void
    {
        // Arrange
        $anchor = $this->makeFutureEvent(1, '2030-01-02 19:00', '2030-01-02 22:00');
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));

        $lockedChild = $this->makeFutureEvent(2, '2030-01-09 19:00', '2030-01-09 22:00', EventStatus::Locked);
        $realignable = $this->makeFutureEvent(3, '2030-01-16 19:00', '2030-01-16 22:00');

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$lockedChild, $realignable]);
        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        // Act
        $plan = $service->planRealignment($anchor, $this->makeWeeklyChange());

        // Assert
        static::assertSame(RealignmentOutcome::SkippedLocked, $plan->items[0]->outcome);
        static::assertNull($plan->items[0]->newStart);
        static::assertSame('2030-01-09 19:00', $plan->items[0]->currentStart->format('Y-m-d H:i'));
        static::assertSame(RealignmentOutcome::Moved, $plan->items[1]->outcome);
        static::assertSame('2030-01-19 20:00', $plan->items[1]->newStart->format('Y-m-d H:i'));
    }

    public function testPlanRealignmentCanceledChildIsSkipped(): void
    {
        // Arrange
        $anchor = $this->makeFutureEvent(1, '2030-01-02 19:00');
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));

        $canceledChild = $this->makeFutureEvent(2, '2030-01-09 19:00');
        $canceledChild->setCanceled(true);

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$canceledChild]);
        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        // Act
        $plan = $service->planRealignment($anchor, $this->makeWeeklyChange());

        // Assert
        static::assertSame(RealignmentOutcome::SkippedCanceled, $plan->items[0]->outcome);
        static::assertNull($plan->items[0]->newStart);
        static::assertSame(0, $plan->movedCount());
    }

    public function testPlanRealignmentChildAlreadyOnPatternIsDateUnchanged(): void
    {
        // Arrange
        $anchor = $this->makeFutureEvent(1, '2030-01-05 19:00');
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));

        $onPattern = $this->makeFutureEvent(2, '2030-01-12 19:00');
        $offPattern = $this->makeFutureEvent(3, '2030-01-18 19:00');

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$onPattern, $offPattern]);
        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        $change = new ScheduleChange(
            oldStart: new DateTimeImmutable('2030-01-05 19:00'),
            oldStop: null,
            oldRule: EventInterval::Weekly,
            oldRuleSpec: null,
            newStart: new DateTimeImmutable('2030-01-05 19:00'),
            newStop: null,
            newRule: EventInterval::Weekly,
            newRuleSpec: null,
        );

        // Act
        $plan = $service->planRealignment($anchor, $change);

        // Assert
        static::assertSame(RealignmentOutcome::DateUnchanged, $plan->items[0]->outcome);
        static::assertSame(RealignmentOutcome::Moved, $plan->items[1]->outcome);
        static::assertSame('2030-01-19 19:00', $plan->items[1]->newStart->format('Y-m-d H:i'));
    }

    public function testPlanRealignmentCollectsChildrenFromOldStart(): void
    {
        // Arrange
        $anchor = $this->makeFutureEvent(1, '2030-01-02 19:00');
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));

        $betweenChild = $this->makeFutureEvent(2, '2030-01-09 19:00');

        $repo = $this->createMock(EventRepository::class);
        $repo
            ->expects($this->once())
            ->method('findFollowUpEvents')
            ->with(9, self::callback(static fn(DateTimeImmutable $bound): bool => $bound->format('Y-m-d H:i') === '2030-01-02 19:00'))
            ->willReturn([$betweenChild]);
        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        // Act
        $plan = $service->planRealignment($anchor, $this->makeWeeklyChange());

        // Assert
        static::assertCount(1, $plan->items);
        static::assertSame(2, $plan->items[0]->eventId);
    }

    public function testPlanRealignmentExcludesPastChildren(): void
    {
        // Arrange
        $anchor = $this->makeFutureEvent(1, '2020-01-02 19:00');
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));

        $pastChild = $this->makeFutureEvent(2, '2020-01-09 19:00');
        $futureChild = $this->makeFutureEvent(3, '2030-01-16 19:00');

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$pastChild, $futureChild]);
        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        // Act
        $plan = $service->planRealignment($anchor, $this->makeWeeklyChange());

        // Assert
        static::assertCount(1, $plan->items);
        static::assertSame(3, $plan->items[0]->eventId);
    }

    public function testPlanRealignmentWithoutSeriesReturnsEmptyPlan(): void
    {
        // Arrange
        $anchor = $this->makeFutureEvent(1, '2030-01-02 19:00');

        $service = $this->createService($this->createStub(EventRepository::class), $this->createStub(EntityManagerInterface::class));

        // Act
        $plan = $service->planRealignment($anchor, $this->makeWeeklyChange());

        // Assert
        static::assertTrue($plan->isEmpty());
        static::assertNull($plan->seriesId);
        static::assertNull($plan->rule);
    }

    public function testPlanRealignmentOnClosedSeriesReturnsEmptyPlan(): void
    {
        // Arrange
        $anchor = $this->makeFutureEvent(2, '2030-01-09 19:00');
        $anchor->setSeries($this->makeSeries(9, null));

        $service = $this->createService($this->createStub(EventRepository::class), $this->createStub(EntityManagerInterface::class));

        $change = new ScheduleChange(
            oldStart: new DateTimeImmutable('2030-01-09 19:00'),
            oldStop: null,
            oldRule: null,
            oldRuleSpec: null,
            newStart: new DateTimeImmutable('2030-01-10 19:00'),
            newStop: null,
            newRule: null,
            newRuleSpec: null,
        );

        // Act
        $plan = $service->planRealignment($anchor, $change);

        // Assert
        static::assertTrue($plan->isEmpty());
        static::assertNull($plan->seriesId);
        static::assertNull($plan->rule);
    }

    public function testPlanRealignmentResolvesRuleFromSeriesWhenChangeCarriesNone(): void
    {
        // Arrange
        $anchor = $this->makeFutureEvent(1, '2030-01-02 19:00');
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));

        $child = $this->makeFutureEvent(2, '2030-01-09 19:00');

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$child]);
        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        $change = new ScheduleChange(
            oldStart: new DateTimeImmutable('2030-01-02 19:00'),
            oldStop: null,
            oldRule: null,
            oldRuleSpec: null,
            newStart: new DateTimeImmutable('2030-01-03 19:00'),
            newStop: null,
            newRule: null,
            newRuleSpec: null,
        );

        // Act
        $plan = $service->planRealignment($anchor, $change);

        // Assert
        static::assertSame(EventInterval::Weekly, $plan->rule);
        static::assertSame(9, $plan->seriesId);
        static::assertCount(1, $plan->items);
    }

    public function testPlanRealignmentRuleChangeToNonRecurringReturnsEmptyPlan(): void
    {
        // Arrange
        $anchor = $this->makeFutureEvent(1, '2030-01-02 19:00');
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));

        $child = $this->makeFutureEvent(2, '2030-01-09 19:00');

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$child]);
        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        $change = new ScheduleChange(
            oldStart: new DateTimeImmutable('2030-01-02 19:00'),
            oldStop: null,
            oldRule: EventInterval::Weekly,
            oldRuleSpec: null,
            newStart: new DateTimeImmutable('2030-01-02 19:00'),
            newStop: null,
            newRule: null,
            newRuleSpec: null,
        );

        // Act
        $plan = $service->planRealignment($anchor, $change);

        // Assert
        static::assertTrue($plan->isEmpty());
        static::assertNull($plan->rule);
    }

    public function testExecuteRealignmentMovesChildRemovesRsvpsAndResetsSentFlags(): void
    {
        // Arrange
        $attendee1 = new UserStub()->setId(10);
        $attendee2 = new UserStub()->setId(11);

        $movedChild = $this->makeFutureEvent(2, '2030-01-09 19:00', '2030-01-09 22:00');
        $movedChild->addRsvp($attendee1);
        $movedChild->addRsvp($attendee2);
        $movedChild->setRsvpNotificationSentAt(new DateTimeImmutable('2030-01-01 08:00'));
        $movedChild->setEventReminderSentAt(new DateTimeImmutable('2030-01-01 09:00'));

        $movedItem = new RealignmentItem(
            eventId: 2,
            currentStart: new DateTimeImmutable('2030-01-09 19:00'),
            currentStop: new DateTimeImmutable('2030-01-09 22:00'),
            newStart: new DateTimeImmutable('2030-01-19 20:00'),
            newStop: new DateTimeImmutable('2030-01-19 23:30'),
            rsvpCount: 2,
            outcome: RealignmentOutcome::Moved,
        );
        $unchangedItem = new RealignmentItem(
            eventId: 3,
            currentStart: new DateTimeImmutable('2030-01-16 19:00'),
            currentStop: null,
            newStart: new DateTimeImmutable('2030-01-16 19:00'),
            newStop: null,
            rsvpCount: 1,
            outcome: RealignmentOutcome::DateUnchanged,
        );
        $plan = new RealignmentPlan(9, 1, EventInterval::Weekly, null, [$movedItem, $unchangedItem]);

        $repo = $this->createMock(EventRepository::class);
        $repo->expects($this->once())->method('find')->with(2)->willReturn($movedChild);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('persist')->with($movedChild);
        $em->expects($this->once())->method('flush');

        $service = $this->createService($repo, $em);

        // Act
        $result = $service->executeRealignment($plan);

        // Assert
        static::assertSame(1, $result->movedCount);
        static::assertSame('2030-01-19 20:00', $movedChild->getStart()->format('Y-m-d H:i'));
        static::assertSame('2030-01-19 23:30', $movedChild->getStop()->format('Y-m-d H:i'));
        static::assertCount(0, $movedChild->getRsvp());
        static::assertNull($movedChild->getRsvpNotificationSentAt());
        static::assertNull($movedChild->getEventReminderSentAt());
        static::assertSame($attendee1, $result->removedAttendees[10]['user']);
        static::assertSame('2030-01-09 19:00', $result->removedAttendees[10]['dates'][0]->format('Y-m-d H:i'));
        static::assertSame($attendee2, $result->removedAttendees[11]['user']);
    }

    public function testExecuteRealignmentClearsTheExternalRsvpCountOfAMovedChild(): void
    {
        // Arrange
        $movedChild = $this->makeFutureEvent(2, '2030-01-09 19:00');
        $movedChild->setExternalRsvp(12);

        $movedItem = new RealignmentItem(
            eventId: 2,
            currentStart: new DateTimeImmutable('2030-01-09 19:00'),
            currentStop: null,
            newStart: new DateTimeImmutable('2030-01-19 20:00'),
            newStop: null,
            rsvpCount: 0,
            outcome: RealignmentOutcome::Moved,
        );
        $plan = new RealignmentPlan(9, 1, EventInterval::Weekly, null, [$movedItem]);

        $repo = $this->createMock(EventRepository::class);
        $repo->expects($this->once())->method('find')->with(2)->willReturn($movedChild);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('persist')->with($movedChild);
        $em->expects($this->once())->method('flush');

        $service = $this->createService($repo, $em);

        // Act
        $service->executeRealignment($plan);

        // Assert
        static::assertSame(0, $movedChild->getExternalRsvp());
    }

    public function testPlanRealignmentReturnsUnmovedItemsWhenTheCustomSpecCannotBeParsed(): void
    {
        // Arrange
        $anchor = $this->makeFutureEvent(1, '2030-01-02 19:00');
        $anchor->setSeries($this->makeSeries(9, EventInterval::Custom, 'FREQ=NONSENSE'));

        $child = $this->makeFutureEvent(2, '2030-01-09 19:00');

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$child]);
        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        $change = new ScheduleChange(
            oldStart: new DateTimeImmutable('2030-01-02 19:00'),
            oldStop: null,
            oldRule: EventInterval::Custom,
            oldRuleSpec: 'FREQ=NONSENSE',
            newStart: new DateTimeImmutable('2030-01-05 19:00'),
            newStop: null,
            newRule: EventInterval::Custom,
            newRuleSpec: 'FREQ=NONSENSE',
        );

        // Act
        $plan = $service->planRealignment($anchor, $change);

        // Assert
        static::assertSame(0, $plan->movedCount());
    }

    public function testUpdateRecurringEventsUpdatesExistingFollowUpTranslation(): void
    {
        // Arrange
        $anchor = $this->makeEvent(1);
        $anchor->setSeries($this->makeSeries(9, EventInterval::Monthly));

        $anchorTranslation = new EventTranslation();
        $anchorTranslation->setLanguage('de');
        $anchorTranslation->setTitle('Neuer Titel');
        $anchorTranslation->setTeaser('Neuer Teaser');
        $anchorTranslation->setDescription('Neue Beschreibung');
        $anchor->addTranslation($anchorTranslation);

        // Arrange
        $child = $this->makeEvent(2);
        $existingTranslation = new EventTranslation();
        $existingTranslation->setLanguage('de');
        $existingTranslation->setTitle('Alter Titel');
        $existingTranslation->setTeaser('Alter Teaser');
        $existingTranslation->setDescription('Alte Beschreibung');
        $child->addTranslation($existingTranslation);

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$child]);

        $em = $this->createStub(EntityManagerInterface::class);
        $service = $this->createService($repo, $em);

        // Act
        $service->updateRecurringEvents($anchor);

        // Assert
        $childTranslation = $child->findTranslation('de');
        static::assertNotNull($childTranslation);
        static::assertSame('Neuer Titel', $childTranslation->getTitle());
        static::assertSame('Neuer Teaser', $childTranslation->getTeaser());
        static::assertSame('Neue Beschreibung', $childTranslation->getDescription());
    }

    public function testFillUntitledFollowersWithoutSeriesReturnsZero(): void
    {
        // Arrange
        $event = $this->makeEvent(1);
        $event->addTranslation($this->makeTranslation('en', 'Title'));

        $repo = $this->createMock(EventRepository::class);
        $repo->expects($this->never())->method('findFollowUpEvents');

        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        // Act
        $result = $service->fillUntitledFollowers($event);

        // Assert
        static::assertSame(0, $result);
    }

    public function testFillUntitledFollowersFillsAnEmptyTitleAndCreatesAMissingLocale(): void
    {
        // Arrange
        $anchor = $this->makeEvent(1);
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));
        $anchor->addTranslation($this->makeTranslation('en', 'Film night', 'Teaser', 'Description'));
        $anchor->addTranslation($this->makeTranslation('de', 'Filmabend'));

        $child = $this->makeEvent(2);
        $child->addTranslation($this->makeTranslation('en', ''));

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$child]);

        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        // Act
        $result = $service->fillUntitledFollowers($anchor);

        // Assert
        static::assertSame(1, $result);
        static::assertSame('Film night', $child->findTranslation('en')?->getTitle());
        static::assertSame('Teaser', $child->findTranslation('en')?->getTeaser());
        static::assertSame('Description', $child->findTranslation('en')?->getDescription());
        static::assertSame('Filmabend', $child->findTranslation('de')?->getTitle());
    }

    public function testFillUntitledFollowersLeavesATitledFollowerAlone(): void
    {
        // Arrange
        $anchor = $this->makeEvent(1);
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));
        $anchor->addTranslation($this->makeTranslation('en', 'New title', 'New teaser'));

        $child = $this->makeEvent(2);
        $child->addTranslation($this->makeTranslation('en', 'Own title', 'Own teaser'));

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$child]);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('flush');

        $service = $this->createService($repo, $em);

        // Act
        $result = $service->fillUntitledFollowers($anchor);

        // Assert
        static::assertSame(0, $result);
        static::assertSame('Own title', $child->findTranslation('en')?->getTitle());
        static::assertSame('Own teaser', $child->findTranslation('en')?->getTeaser());
    }

    public function testFillUntitledFollowersSkipsLockedMembersAndTheAnchor(): void
    {
        // Arrange
        $anchor = $this->makeEvent(1);
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));
        $anchor->addTranslation($this->makeTranslation('en', 'Title'));

        $locked = $this->makeEvent(2, EventStatus::Locked);
        $open = $this->makeEvent(3);

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$anchor, $locked, $open]);

        $dispatcher = $this->createMock(EntityActionDispatcher::class);
        $dispatcher->expects($this->once())->method('dispatch')->with(EntityAction::UpdateEvent, 3);

        $service = new RecurringService(
            repo: $repo,
            seriesRepo: $this->createStub(EventSeriesRepository::class),
            rsvpGuestRepo: $this->createStub(RsvpGuestRepository::class),
            em: $this->createStub(EntityManagerInterface::class),
            entityActionDispatcher: $dispatcher,
            recurrenceResolver: new RecurrenceResolver(),
            calculator: new OccurrenceCalculator(),
            clock: new MockClock(new DateTimeImmutable(self::NOW)),
        );

        // Act
        $result = $service->fillUntitledFollowers($anchor);

        // Assert
        static::assertSame(1, $result);
        static::assertNull($locked->findTranslation('en'));
        static::assertSame('Title', $open->findTranslation('en')?->getTitle());
    }

    public function testFillUntitledFollowersIgnoresAnUntitledSourceLocale(): void
    {
        // Arrange
        $anchor = $this->makeEvent(1);
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));
        $anchor->addTranslation($this->makeTranslation('de', ''));

        $child = $this->makeEvent(2);

        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$child]);

        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        // Act
        $result = $service->fillUntitledFollowers($anchor);

        // Assert
        static::assertSame(0, $result);
        static::assertNull($child->findTranslation('de'));
    }

    public function testSeriesFollowersSeparatesTheLockedMembersAndDropsTheAnchor(): void
    {
        // Arrange
        $anchor = $this->makeEvent(1);
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));
        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$anchor, $this->makeEvent(2, EventStatus::Locked), $this->makeEvent(3), $this->makeEvent(4)]);
        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        // Act
        $followers = $service->seriesFollowers($anchor);

        // Assert
        static::assertSame([3, 4], array_map(static fn($event): ?int => $event->getId(), $followers['writable']));
        static::assertSame(1, $followers['locked']);
    }

    public function testWriteFollowerTranslationsTouchesOnlyTheGivenLocaleOnUnlockedFollowers(): void
    {
        // Arrange
        $anchor = $this->makeEvent(1);
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));
        $anchor->addTranslation($this->makeTranslation('en', 'Fixed title'));
        $locked = $this->makeEvent(2, EventStatus::Locked);
        $locked->addTranslation($this->makeTranslation('en', 'Wrong title'));
        $open = $this->makeEvent(3);
        $open->addTranslation($this->makeTranslation('en', 'Wrong title', 'Own teaser'));
        $open->addTranslation($this->makeTranslation('de', 'Falscher Titel'));
        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$anchor, $locked, $open]);
        $dispatcher = $this->createMock(EntityActionDispatcher::class);
        $dispatcher->expects($this->once())->method('dispatch')->with(EntityAction::UpdateEvent, 3);
        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class), dispatcher: $dispatcher);

        // Act
        $written = $service->writeFollowerTranslations($anchor, 'en', static fn(EventTranslation $translation) => $translation->setTitle('Fixed title'));

        // Assert
        static::assertSame(1, $written);
        static::assertSame('Fixed title', $open->findTranslation('en')?->getTitle());
        static::assertSame('Own teaser', $open->findTranslation('en')?->getTeaser());
        static::assertSame('Falscher Titel', $open->findTranslation('de')?->getTitle());
        static::assertSame('Wrong title', $locked->findTranslation('en')?->getTitle());
    }

    public function testWriteFollowerTranslationsCopiesTheAnchorLocaleIntoAFollowerWithoutIt(): void
    {
        // Arrange
        $anchor = $this->makeEvent(1);
        $anchor->setSeries($this->makeSeries(9, EventInterval::Weekly));
        $anchor->addTranslation($this->makeTranslation('fr', 'Soirée film', 'Accroche', 'Description'));
        $child = $this->makeEvent(2);
        $child->addTranslation($this->makeTranslation('en', 'Film night'));
        $repo = $this->createStub(EventRepository::class);
        $repo->method('findFollowUpEvents')->willReturn([$child]);
        $service = $this->createService($repo, $this->createStub(EntityManagerInterface::class));

        // Act
        $service->writeFollowerTranslations($anchor, 'fr', static fn(EventTranslation $translation) => $translation->setTeaser('never called'));

        // Assert
        static::assertSame('Soirée film', $child->findTranslation('fr')?->getTitle());
        static::assertSame('Accroche', $child->findTranslation('fr')?->getTeaser());
        static::assertSame('Film night', $child->findTranslation('en')?->getTitle());
    }

    private function makeTranslation(string $language, string $title, ?string $teaser = null, string $description = ''): EventTranslation
    {
        $translation = new EventTranslation();
        $translation->setLanguage($language);
        $translation->setTitle($title);
        $translation->setTeaser($teaser);
        $translation->setDescription($description);

        return $translation;
    }
}
