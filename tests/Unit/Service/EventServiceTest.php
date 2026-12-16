<?php declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Activity\ActivityService;
use App\Comment\AttachmentService;
use App\Comment\CommentService;
use App\Comment\TargetRegistry;
use App\Emails\Types\NotificationEventCanceledEmail;
use App\Entity\EventItemAssociation;
use App\Entity\EventTranslation;
use App\EntityActionDispatcher;
use App\EntityActionInterface;
use App\Enum\EntityAction;
use App\Enum\EventInterval;
use App\Enum\EventRsvpFilter;
use App\Enum\EventSortFilter;
use App\Enum\EventTimeFilter;
use App\Enum\EventType;
use App\Item\AssociationService;
use App\Item\AttachControl;
use App\Item\AttachControlType;
use App\Item\TypeProviderInterface;
use App\Item\TypeRegistry;
use App\Repository\CommentRepository;
use App\Repository\EventRepository;
use App\Service\Config\PluginService;
use App\Service\Event\EventService;
use App\Service\Event\ImageBoxProviderInterface;
use App\Service\Event\RecurringService;
use App\Service\Security\ContentSanitizer;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Generator;
use Module\Ballot\Contract\BallotInterface;
use Module\Ballot\Contract\BallotSubject;
use Module\Proposal\Contract\Change\ChangeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Tests\Unit\Stubs\EventSeriesStub;
use Tests\Unit\Stubs\EventStub;
use Tests\Unit\Stubs\UserStub;

class EventServiceTest extends TestCase
{
    public function testStructureListGroupsEventsByYearAndMonth(): void
    {
        // Arrange
        $event1 = new EventStub()
            ->setId(1)
            ->setStart(new DateTimeImmutable('2002-01-01'));
        $event2 = new EventStub()
            ->setId(2)
            ->setStart(new DateTimeImmutable('2002-01-05'));
        $event3 = new EventStub()
            ->setId(3)
            ->setStart(new DateTimeImmutable('2002-01-07'));
        $event4 = new EventStub()
            ->setId(4)
            ->setStart(new DateTimeImmutable('2002-04-02'));
        $event5 = new EventStub()
            ->setId(5)
            ->setStart(new DateTimeImmutable('2002-04-04'));

        $eventList = [$event4, $event1, $event3, $event5, $event2];

        $subject = new EventService(
            repo: $this->createStub(EventRepository::class),
            em: $this->createStub(EntityManagerInterface::class),
            notificationEventCanceledEmail: $this->createStub(NotificationEventCanceledEmail::class),
            pluginService: $this->createStub(PluginService::class),
            recurringEventService: $this->createStub(RecurringService::class),
            itemAssociationService: $this->createStub(AssociationService::class),
            itemTypeRegistry: $this->createStub(TypeRegistry::class),
            plugins: [],
            imageBoxProviders: [],
            commentService: $this->commentService(),
            changeProposals: $this->createStub(ChangeInterface::class),
            ballots: $this->createStub(BallotInterface::class),
            entityActionDispatcher: new EntityActionDispatcher([]),
            activityService: $this->createStub(ActivityService::class),
            cmsContent: $this->createStub(HtmlSanitizerInterface::class),
        );

        // Act
        $method = new ReflectionClass($subject)->getMethod('structureList');

        $result = $method->invoke($subject, $eventList);

        // Assert
        static::assertArrayHasKey('2002-01', $result);
        static::assertArrayHasKey('2002-04', $result);

        static::assertSame('2002-01', $result['2002-01']['start']->format('Y-m'));
        static::assertCount(3, $result['2002-01']['events']);

        static::assertSame('2002-04', $result['2002-04']['start']->format('Y-m'));
        static::assertCount(2, $result['2002-04']['events']);
    }

    #[DataProvider('filteredListDataProvider')]
    public function testGetFilteredListAppliesCorrectCriteria(EventTimeFilter $time, EventSortFilter $sort, EventType $types, EventRsvpFilter $rsvp): void
    {
        // Arrange
        $repoMock = $this->createMock(EventRepository::class);
        $repoMock->expects($this->once())->method('findByFilters')->with($time, $sort, $types, null, $rsvp)->willReturn([]);

        $subject = new EventService(
            repo: $repoMock,
            em: $this->createStub(EntityManagerInterface::class),
            notificationEventCanceledEmail: $this->createStub(NotificationEventCanceledEmail::class),
            pluginService: $this->createStub(PluginService::class),
            recurringEventService: $this->createStub(RecurringService::class),
            itemAssociationService: $this->createStub(AssociationService::class),
            itemTypeRegistry: $this->createStub(TypeRegistry::class),
            plugins: [],
            imageBoxProviders: [],
            commentService: $this->commentService(),
            changeProposals: $this->createStub(ChangeInterface::class),
            ballots: $this->createStub(BallotInterface::class),
            entityActionDispatcher: new EntityActionDispatcher([]),
            activityService: $this->createStub(ActivityService::class),
            cmsContent: $this->createStub(HtmlSanitizerInterface::class),
        );

        // Act
        $result = $subject->getFilteredList($time, $sort, $types, $rsvp);

        // Assert
        static::assertSame([], $result);
    }

    public static function filteredListDataProvider(): Generator
    {
        yield 'all events sorted newest first' => [
            'time' => EventTimeFilter::All,
            'sort' => EventSortFilter::NewToOld,
            'types' => EventType::All,
            'rsvp' => EventRsvpFilter::All,
        ];
    }

    public function testCancelEventSetsCanceledFlagAndSendsNotifications(): void
    {
        // Arrange
        $user1 = new UserStub()->setId(1);
        $user2 = new UserStub()->setId(2);

        $event = new EventStub()
            ->setId(1)
            ->setStart(new DateTimeImmutable('+1 week'));
        $event->addRsvp($user1);
        $event->addRsvp($user2);

        $emMock = $this->createMock(EntityManagerInterface::class);
        $emMock->expects($this->once())->method('persist')->with($event);
        $emMock->expects($this->once())->method('flush');

        $emailMock = $this->createMock(NotificationEventCanceledEmail::class);
        $emailMock->expects($this->exactly(2))->method('send');

        $subject = new EventService(
            repo: $this->createStub(EventRepository::class),
            em: $emMock,
            notificationEventCanceledEmail: $emailMock,
            pluginService: $this->createStub(PluginService::class),
            recurringEventService: $this->createStub(RecurringService::class),
            itemAssociationService: $this->createStub(AssociationService::class),
            itemTypeRegistry: $this->createStub(TypeRegistry::class),
            plugins: [],
            imageBoxProviders: [],
            commentService: $this->commentService(),
            changeProposals: $this->createStub(ChangeInterface::class),
            ballots: $this->createStub(BallotInterface::class),
            entityActionDispatcher: new EntityActionDispatcher([]),
            activityService: $this->createStub(ActivityService::class),
            cmsContent: $this->createStub(HtmlSanitizerInterface::class),
        );

        // Act
        $subject->cancelEvent($event);

        // Assert
        static::assertTrue($event->isCanceled());
    }

    public function testCancelingTwiceMailsOneRound(): void
    {
        // Arrange
        $user = new UserStub()->setId(1);
        $event = new EventStub()
            ->setId(1)
            ->setStart(new DateTimeImmutable('+1 week'));
        $event->addRsvp($user);

        $emMock = $this->createMock(EntityManagerInterface::class);
        $emMock->expects($this->once())->method('flush');

        $emailMock = $this->createMock(NotificationEventCanceledEmail::class);
        $emailMock->expects($this->once())->method('send');

        $subject = $this->subjectWith($emMock, $emailMock);

        // Act
        $subject->cancelEvent($event);
        $subject->cancelEvent($event);

        // Assert
        static::assertTrue($event->isCanceled());
    }

    public function testRecancelingInsideTheNoticeWindowDoesNotMailAgain(): void
    {
        // Arrange
        $event = new EventStub()
            ->setId(1)
            ->setStart(new DateTimeImmutable('+1 week'));
        $event->addRsvp(new UserStub()->setId(1));

        $emailMock = $this->createMock(NotificationEventCanceledEmail::class);
        $emailMock->expects($this->once())->method('send');

        $subject = $this->subjectWith($this->createStub(EntityManagerInterface::class), $emailMock);

        // Act
        $subject->cancelEvent($event);
        $subject->uncancelEvent($event);
        $subject->cancelEvent($event);

        // Assert
        static::assertTrue($event->isCanceled());
    }

    public function testCancelEventWithNoRsvpsDoesNotSendEmails(): void
    {
        // Arrange
        $event = new EventStub()
            ->setId(1)
            ->setStart(new DateTimeImmutable('+1 week'));

        $emMock = $this->createMock(EntityManagerInterface::class);
        $emMock->expects($this->once())->method('persist')->with($event);
        $emMock->expects($this->once())->method('flush');

        $emailMock = $this->createMock(NotificationEventCanceledEmail::class);
        $emailMock->expects($this->never())->method('send');

        $subject = new EventService(
            repo: $this->createStub(EventRepository::class),
            em: $emMock,
            notificationEventCanceledEmail: $emailMock,
            pluginService: $this->createStub(PluginService::class),
            recurringEventService: $this->createStub(RecurringService::class),
            itemAssociationService: $this->createStub(AssociationService::class),
            itemTypeRegistry: $this->createStub(TypeRegistry::class),
            plugins: [],
            imageBoxProviders: [],
            commentService: $this->commentService(),
            changeProposals: $this->createStub(ChangeInterface::class),
            ballots: $this->createStub(BallotInterface::class),
            entityActionDispatcher: new EntityActionDispatcher([]),
            activityService: $this->createStub(ActivityService::class),
            cmsContent: $this->createStub(HtmlSanitizerInterface::class),
        );

        // Act
        $subject->cancelEvent($event);

        // Assert
        static::assertTrue($event->isCanceled());
    }

    public function testCancelPastEventDoesNotSendNotifications(): void
    {
        // Arrange
        $user = new UserStub()->setId(1);
        $event = new EventStub()
            ->setId(1)
            ->setStart(new DateTimeImmutable('-1 week'));
        $event->addRsvp($user);

        $emMock = $this->createMock(EntityManagerInterface::class);
        $emMock->expects($this->once())->method('persist')->with($event);
        $emMock->expects($this->once())->method('flush');

        $emailMock = $this->createMock(NotificationEventCanceledEmail::class);
        $emailMock->expects($this->never())->method('send');

        $subject = new EventService(
            repo: $this->createStub(EventRepository::class),
            em: $emMock,
            notificationEventCanceledEmail: $emailMock,
            pluginService: $this->createStub(PluginService::class),
            recurringEventService: $this->createStub(RecurringService::class),
            itemAssociationService: $this->createStub(AssociationService::class),
            itemTypeRegistry: $this->createStub(TypeRegistry::class),
            plugins: [],
            imageBoxProviders: [],
            commentService: $this->commentService(),
            changeProposals: $this->createStub(ChangeInterface::class),
            ballots: $this->createStub(BallotInterface::class),
            entityActionDispatcher: new EntityActionDispatcher([]),
            activityService: $this->createStub(ActivityService::class),
            cmsContent: $this->createStub(HtmlSanitizerInterface::class),
        );

        // Act
        $subject->cancelEvent($event);

        // Assert
        static::assertTrue($event->isCanceled());
    }

    public function testUncancelEventRemovesCanceledFlag(): void
    {
        // Arrange
        $event = new EventStub()->setId(1);
        $event->setCanceled(true);

        $emMock = $this->createMock(EntityManagerInterface::class);
        $emMock->expects($this->once())->method('persist')->with($event);
        $emMock->expects($this->once())->method('flush');

        $subject = new EventService(
            repo: $this->createStub(EventRepository::class),
            em: $emMock,
            notificationEventCanceledEmail: $this->createStub(NotificationEventCanceledEmail::class),
            pluginService: $this->createStub(PluginService::class),
            recurringEventService: $this->createStub(RecurringService::class),
            itemAssociationService: $this->createStub(AssociationService::class),
            itemTypeRegistry: $this->createStub(TypeRegistry::class),
            plugins: [],
            imageBoxProviders: [],
            commentService: $this->commentService(),
            changeProposals: $this->createStub(ChangeInterface::class),
            ballots: $this->createStub(BallotInterface::class),
            entityActionDispatcher: new EntityActionDispatcher([]),
            activityService: $this->createStub(ActivityService::class),
            cmsContent: $this->createStub(HtmlSanitizerInterface::class),
        );

        // Act
        $subject->uncancelEvent($event);

        // Assert
        static::assertFalse($event->isCanceled());
    }

    public function testUpdateRecurringEventsWithNoRecurringReturnZero(): void
    {
        // Arrange
        $event = new EventStub()->setId(1);

        $recurringServiceMock = $this->createMock(RecurringService::class);
        $recurringServiceMock->expects($this->once())->method('updateRecurringEvents')->with($event)->willReturn(0);

        $subject = new EventService(
            repo: $this->createStub(EventRepository::class),
            em: $this->createStub(EntityManagerInterface::class),
            notificationEventCanceledEmail: $this->createStub(NotificationEventCanceledEmail::class),
            pluginService: $this->createStub(PluginService::class),
            recurringEventService: $recurringServiceMock,
            itemAssociationService: $this->createStub(AssociationService::class),
            itemTypeRegistry: $this->createStub(TypeRegistry::class),
            plugins: [],
            imageBoxProviders: [],
            commentService: $this->commentService(),
            changeProposals: $this->createStub(ChangeInterface::class),
            ballots: $this->createStub(BallotInterface::class),
            entityActionDispatcher: new EntityActionDispatcher([]),
            activityService: $this->createStub(ActivityService::class),
            cmsContent: $this->createStub(HtmlSanitizerInterface::class),
        );

        // Act & Assert
        static::assertSame(0, $subject->updateRecurringEvents($event));
    }

    public function testUpdateRecurringEventsWithSeriesMemberReturnsCount(): void
    {
        // Arrange
        $parent = new EventStub()
            ->setId(1)
            ->setSeries(
                new EventSeriesStub()
                    ->setId(9)
                    ->setRule(EventInterval::Weekly),
            );
        $parent->setStart(new DateTimeImmutable('2025-01-01 10:00:00'));

        $recurringServiceMock = $this->createMock(RecurringService::class);
        $recurringServiceMock->expects($this->once())->method('updateRecurringEvents')->with($parent)->willReturn(1);

        $subject = new EventService(
            repo: $this->createStub(EventRepository::class),
            em: $this->createStub(EntityManagerInterface::class),
            notificationEventCanceledEmail: $this->createStub(NotificationEventCanceledEmail::class),
            pluginService: $this->createStub(PluginService::class),
            recurringEventService: $recurringServiceMock,
            itemAssociationService: $this->createStub(AssociationService::class),
            itemTypeRegistry: $this->createStub(TypeRegistry::class),
            plugins: [],
            imageBoxProviders: [],
            commentService: $this->commentService(),
            changeProposals: $this->createStub(ChangeInterface::class),
            ballots: $this->createStub(BallotInterface::class),
            entityActionDispatcher: new EntityActionDispatcher([]),
            activityService: $this->createStub(ActivityService::class),
            cmsContent: $this->createStub(HtmlSanitizerInterface::class),
        );

        // Act & Assert
        static::assertSame(1, $subject->updateRecurringEvents($parent));
    }

    public function testCancelEventSendsEmailsAndFlushes(): void
    {
        // Arrange
        $user = new UserStub()
            ->setId(1)
            ->setEmail('test@example.com');
        $event = new EventStub()
            ->setId(1)
            ->setStart(new DateTimeImmutable('+1 week'));
        $event->addRsvp($user);

        $emMock = $this->createMock(EntityManagerInterface::class);
        $emMock->expects($this->once())->method('persist')->with($event);
        $emMock->expects($this->once())->method('flush');

        $emailMock = $this->createMock(NotificationEventCanceledEmail::class);
        $emailMock->expects($this->once())->method('send')->with(['user' => $user, 'event' => $event]);

        $subject = new EventService(
            repo: $this->createStub(EventRepository::class),
            em: $emMock,
            notificationEventCanceledEmail: $emailMock,
            pluginService: $this->createStub(PluginService::class),
            recurringEventService: $this->createStub(RecurringService::class),
            itemAssociationService: $this->createStub(AssociationService::class),
            itemTypeRegistry: $this->createStub(TypeRegistry::class),
            plugins: [],
            imageBoxProviders: [],
            commentService: $this->commentService(),
            changeProposals: $this->createStub(ChangeInterface::class),
            ballots: $this->createStub(BallotInterface::class),
            entityActionDispatcher: new EntityActionDispatcher([]),
            activityService: $this->createStub(ActivityService::class),
            cmsContent: $this->createStub(HtmlSanitizerInterface::class),
        );

        // Act & Assert
        $subject->cancelEvent($event);
        static::assertTrue($event->isCanceled());
    }

    public function testUpdateRecurringEventsWithAutoMemberDelegates(): void
    {
        // Arrange
        $child = new EventStub()
            ->setId(2)
            ->setSeries(
                new EventSeriesStub()
                    ->setId(9)
                    ->setRule(EventInterval::Weekly),
            )
            ->setStart(new DateTimeImmutable('+1 week'));

        $recurringServiceMock = $this->createMock(RecurringService::class);
        $recurringServiceMock->expects($this->once())->method('updateRecurringEvents')->with($child)->willReturn(1);

        $subject = new EventService(
            repo: $this->createStub(EventRepository::class),
            em: $this->createStub(EntityManagerInterface::class),
            notificationEventCanceledEmail: $this->createStub(NotificationEventCanceledEmail::class),
            pluginService: $this->createStub(PluginService::class),
            recurringEventService: $recurringServiceMock,
            itemAssociationService: $this->createStub(AssociationService::class),
            itemTypeRegistry: $this->createStub(TypeRegistry::class),
            plugins: [],
            imageBoxProviders: [],
            commentService: $this->commentService(),
            changeProposals: $this->createStub(ChangeInterface::class),
            ballots: $this->createStub(BallotInterface::class),
            entityActionDispatcher: new EntityActionDispatcher([]),
            activityService: $this->createStub(ActivityService::class),
            cmsContent: $this->createStub(HtmlSanitizerInterface::class),
        );

        // Act & Assert
        static::assertSame(1, $subject->updateRecurringEvents($child));
    }

    public function testUpdateRecurringEventsWithClosedSeriesReturnsZero(): void
    {
        // Arrange
        $child = new EventStub()
            ->setId(2)
            ->setSeries(
                new EventSeriesStub()
                    ->setId(9)
                    ->setRule(null),
            )
            ->setStart(new DateTimeImmutable('+1 week'));

        $recurringServiceMock = $this->createMock(RecurringService::class);
        $recurringServiceMock->expects($this->once())->method('updateRecurringEvents')->with($child)->willReturn(0);

        $subject = new EventService(
            repo: $this->createStub(EventRepository::class),
            em: $this->createStub(EntityManagerInterface::class),
            notificationEventCanceledEmail: $this->createStub(NotificationEventCanceledEmail::class),
            pluginService: $this->createStub(PluginService::class),
            recurringEventService: $recurringServiceMock,
            itemAssociationService: $this->createStub(AssociationService::class),
            itemTypeRegistry: $this->createStub(TypeRegistry::class),
            plugins: [],
            imageBoxProviders: [],
            commentService: $this->commentService(),
            changeProposals: $this->createStub(ChangeInterface::class),
            ballots: $this->createStub(BallotInterface::class),
            entityActionDispatcher: new EntityActionDispatcher([]),
            activityService: $this->createStub(ActivityService::class),
            cmsContent: $this->createStub(HtmlSanitizerInterface::class),
        );

        // Act & Assert
        static::assertSame(0, $subject->updateRecurringEvents($child));
    }

    public function testTheFirstActivePluginClaimingTheImageBoxWins(): void
    {
        // Arrange
        $subject = $this->serviceWithImageBoxProviders(
            ['photos', 'films'],
            $this->imageBoxProvider('films', '<div>films</div>'),
            $this->imageBoxProvider('photos', '<div>photos</div>'),
        );

        // Act & Assert
        static::assertSame('<div>films</div>', $subject->getPluginImageBox(4));
    }

    public function testAnInactivePluginNeverClaimsTheImageBox(): void
    {
        // Arrange
        $subject = $this->serviceWithImageBoxProviders(
            ['films'],
            $this->imageBoxProvider('photos', '<div>photos</div>'),
            $this->imageBoxProvider('films', null),
        );

        // Act & Assert
        static::assertNull($subject->getPluginImageBox(4));
    }

    private function imageBoxProvider(string $pluginKey, ?string $markup): ImageBoxProviderInterface
    {
        $provider = $this->createStub(ImageBoxProviderInterface::class);
        $provider->method('getPluginKey')->willReturn($pluginKey);
        $provider->method('renderImageBox')->willReturn($markup);

        return $provider;
    }

    /** @param list<string> $activePlugins */
    private function serviceWithImageBoxProviders(array $activePlugins, ImageBoxProviderInterface ...$providers): EventService
    {
        $pluginService = $this->createStub(PluginService::class);
        $pluginService->method('getActiveList')->willReturn($activePlugins);

        return new EventService(
            repo: $this->createStub(EventRepository::class),
            em: $this->createStub(EntityManagerInterface::class),
            notificationEventCanceledEmail: $this->createStub(NotificationEventCanceledEmail::class),
            pluginService: $pluginService,
            recurringEventService: $this->createStub(RecurringService::class),
            itemAssociationService: $this->createStub(AssociationService::class),
            itemTypeRegistry: $this->createStub(TypeRegistry::class),
            plugins: [],
            imageBoxProviders: $providers,
            commentService: $this->commentService(),
            changeProposals: $this->createStub(ChangeInterface::class),
            ballots: $this->createStub(BallotInterface::class),
            entityActionDispatcher: new EntityActionDispatcher([]),
            activityService: $this->createStub(ActivityService::class),
            cmsContent: $this->createStub(HtmlSanitizerInterface::class),
        );
    }

    public function testItemHeadingKeyUsesTheProviderOfASingleAttachedType(): void
    {
        // Arrange
        $subject = $this->buildHeadingSubject(['books', 'books'], ['books' => 'books.event_heading']);

        // Act
        $result = $subject->getItemHeadingKey(1, null);

        // Assert
        $this->assertSame('books.event_heading', $result);
    }

    public function testItemHeadingKeyFallsBackToGenericForMixedTypes(): void
    {
        // Arrange
        $subject = $this->buildHeadingSubject(['books', 'films'], ['books' => 'books.event_heading', 'films' => 'films.event_heading']);

        // Act
        $result = $subject->getItemHeadingKey(1, null);

        // Assert
        $this->assertSame('item.heading', $result);
    }

    public function testItemHeadingKeyUsesTheOnlyAttachableTypeWithoutAttachments(): void
    {
        // Arrange
        $subject = $this->buildHeadingSubject([], ['films' => 'films.event_heading']);
        $control = new AttachControl(1, [$this->attachType('films')]);

        // Act
        $result = $subject->getItemHeadingKey(1, $control);

        // Assert
        $this->assertSame('films.event_heading', $result);
    }

    public function testItemHeadingKeyIsGenericWithoutAttachmentsAndSeveralAttachableTypes(): void
    {
        // Arrange
        $subject = $this->buildHeadingSubject([], ['films' => 'films.event_heading', 'books' => 'books.event_heading']);
        $control = new AttachControl(1, [$this->attachType('films'), $this->attachType('books')]);

        // Act
        $result = $subject->getItemHeadingKey(1, $control);

        // Assert
        $this->assertSame('item.heading', $result);
    }

    public function testItemHeadingKeyResolvesAnAttachedTypeOfAnInactivePlugin(): void
    {
        // Arrange
        $subject = $this->buildHeadingSubject(['dishes'], ['dishes' => 'dishes.event_heading']);

        // Act
        $result = $subject->getItemHeadingKey(1, new AttachControl(1, []));

        // Assert
        $this->assertSame('dishes.event_heading', $result);
    }

    private function attachType(string $key): AttachControlType
    {
        return new AttachControlType($key, $key . '.item_label', $key . '.attach_heading', $key . '.attach_help', '', []);
    }

    /**
     * @param list<string> $attachedTypes
     * @param array<string, string> $headingKeysByType
     */
    private function buildHeadingSubject(array $attachedTypes, array $headingKeysByType): EventService
    {
        $associations = [];
        foreach ($attachedTypes as $type) {
            $associations[] = new EventItemAssociation()->setItemType($type);
        }

        $associationService = $this->createStub(AssociationService::class);
        $associationService->method('listForEvent')->willReturn($associations);

        $registry = $this->createStub(TypeRegistry::class);
        $registry
            ->method('providerForIncludingInactive')
            ->willReturnCallback(function (string $type) use ($headingKeysByType): ?TypeProviderInterface {
                if (!isset($headingKeysByType[$type])) {
                    return null;
                }
                $provider = $this->createStub(TypeProviderInterface::class);
                $provider->method('getEventHeadingKey')->willReturn($headingKeysByType[$type]);

                return $provider;
            });

        return new EventService(
            repo: $this->createStub(EventRepository::class),
            em: $this->createStub(EntityManagerInterface::class),
            notificationEventCanceledEmail: $this->createStub(NotificationEventCanceledEmail::class),
            pluginService: $this->createStub(PluginService::class),
            recurringEventService: $this->createStub(RecurringService::class),
            itemAssociationService: $associationService,
            itemTypeRegistry: $registry,
            plugins: [],
            imageBoxProviders: [],
            commentService: $this->commentService(),
            changeProposals: $this->createStub(ChangeInterface::class),
            ballots: $this->createStub(BallotInterface::class),
            entityActionDispatcher: new EntityActionDispatcher([]),
            activityService: $this->createStub(ActivityService::class),
            cmsContent: $this->createStub(HtmlSanitizerInterface::class),
        );
    }

    private function subjectWith(EntityManagerInterface $em, NotificationEventCanceledEmail $email): EventService
    {
        return new EventService(
            repo: $this->createStub(EventRepository::class),
            em: $em,
            notificationEventCanceledEmail: $email,
            pluginService: $this->createStub(PluginService::class),
            recurringEventService: $this->createStub(RecurringService::class),
            itemAssociationService: $this->createStub(AssociationService::class),
            itemTypeRegistry: $this->createStub(TypeRegistry::class),
            plugins: [],
            imageBoxProviders: [],
            commentService: $this->commentService(),
            changeProposals: $this->createStub(ChangeInterface::class),
            ballots: $this->createStub(BallotInterface::class),
            entityActionDispatcher: new EntityActionDispatcher([]),
            activityService: $this->createStub(ActivityService::class),
            cmsContent: $this->createStub(HtmlSanitizerInterface::class),
        );
    }

    public function testDeleteClearsTheProposalsAndBallotsOfTheEventAndAnnouncesIt(): void
    {
        // Arrange
        $event = new EventStub()
            ->setId(5)
            ->setStart(new DateTimeImmutable('2030-01-01'));
        $changeProposals = $this->createMock(ChangeInterface::class);
        $changeProposals->expects($this->once())->method('removeForTarget')->with('event', 5);
        $ballots = $this->createMock(BallotInterface::class);
        $ballots->expects($this->once())->method('purgeForSubject')->with(new BallotSubject('event', 5));
        $handler = new class implements EntityActionInterface {
            /** @var list<array{EntityAction, int}> */
            public array $announced = [];

            public function onEntityAction(EntityAction $action, int $entityId): void
            {
                $this->announced[] = [$action, $entityId];
            }
        };
        $subject = new EventService(
            repo: $this->createStub(EventRepository::class),
            em: $this->createStub(EntityManagerInterface::class),
            notificationEventCanceledEmail: $this->createStub(NotificationEventCanceledEmail::class),
            pluginService: $this->createStub(PluginService::class),
            recurringEventService: $this->createStub(RecurringService::class),
            itemAssociationService: $this->createStub(AssociationService::class),
            itemTypeRegistry: $this->createStub(TypeRegistry::class),
            plugins: [],
            imageBoxProviders: [],
            commentService: $this->commentService(),
            changeProposals: $changeProposals,
            ballots: $ballots,
            entityActionDispatcher: new EntityActionDispatcher([$handler]),
            activityService: $this->createStub(ActivityService::class),
            cmsContent: $this->createStub(HtmlSanitizerInterface::class),
        );

        // Act
        $subject->delete($event);

        // Assert
        static::assertSame([[EntityAction::DeleteEvent, 5]], $handler->announced);
    }

    public function testApplyTranslationChangesOnlyTheFieldsGiven(): void
    {
        // Arrange
        $event = new EventStub()->setId(7);
        $event->addTranslation($this->translation('de', 'Titel', 'Anriss'));
        $subject = $this->textSubject($this->createStub(RecurringService::class), $this->createStub(ActivityService::class));

        // Act
        $translation = $subject->applyTranslation($event, 'de', metaDescription: '  Spieleabend in Berlin  ');

        // Assert
        static::assertSame('Titel', $translation->getTitle());
        static::assertSame('Anriss', $translation->getTeaser());
        static::assertSame('Spieleabend in Berlin', $translation->getMetaDescription());
    }

    public function testApplyTranslationStoresAnEmptyMetaDescriptionAsNull(): void
    {
        // Arrange
        $event = new EventStub()->setId(7);
        $existing = $this->translation('en', 'Title', 'Teaser');
        $existing->setMetaDescription('Old description');
        $event->addTranslation($existing);
        $subject = $this->textSubject($this->createStub(RecurringService::class), $this->createStub(ActivityService::class));

        // Act
        $translation = $subject->applyTranslation($event, 'en', metaDescription: '   ');

        // Assert
        static::assertNull($translation->getMetaDescription());
        static::assertSame('Title', $event->getMetaDescription('en'));
    }

    public function testApplyTranslationSanitizesTheDescription(): void
    {
        // Arrange
        $event = new EventStub()->setId(7);
        $subject = $this->textSubject($this->createStub(RecurringService::class), $this->createStub(ActivityService::class));

        // Act
        $translation = $subject->applyTranslation($event, 'en', description: '<p>Hello</p><script>alert(1)</script>');

        // Assert
        static::assertSame('<p>Hello</p>', $translation->getDescription());
    }

    public function testApplyTranslationCreatesAMissingTranslation(): void
    {
        // Arrange
        $event = new EventStub()->setId(7);
        $subject = $this->textSubject($this->createStub(RecurringService::class), $this->createStub(ActivityService::class));

        // Act
        $subject->applyTranslation($event, 'fr', title: 'Soirée jeux');

        // Assert
        $created = $event->findTranslation('fr');
        static::assertNotNull($created);
        static::assertSame('Soirée jeux', $created->getTitle());
        static::assertSame('', $created->getDescription());
        static::assertSame($event, $created->getEvent());
    }

    public function testUpdateTranslationLogsTheEditAndLeavesFollowersAlone(): void
    {
        // Arrange
        $event = new EventStub()->setId(7);
        $event->addTranslation($this->translation('en', 'Title', 'Teaser'));
        $recurring = $this->createMock(RecurringService::class);
        $recurring->expects($this->never())->method('writeFollowerTranslations');
        $activity = $this->createMock(ActivityService::class);
        $activity->expects($this->once())->method('log')->with('core.admin_event_edited', $this->isInstanceOf(UserStub::class), ['event_id' => 7]);
        $subject = $this->textSubject($recurring, $activity);

        // Act
        $followers = $subject->updateTranslation($event, new UserStub(), 'en', metaDescription: 'Board games every Friday');

        // Assert
        static::assertSame(0, $followers);
    }

    public function testUpdateTranslationWritesOnlyTheGivenFieldsIntoFollowers(): void
    {
        // Arrange
        $event = new EventStub()->setId(7);
        $event->addTranslation($this->translation('en', 'Title', 'Teaser'));
        $follower = $this->translation('en', 'Follower title', 'Follower teaser');
        $recurring = $this->createMock(RecurringService::class);
        $recurring
            ->expects($this->once())
            ->method('writeFollowerTranslations')
            ->willReturnCallback(static function (EventStub $anchor, string $locale, callable $write) use ($event, $follower): int {
                static::assertSame($event, $anchor);
                static::assertSame('en', $locale);
                $write($follower);

                return 3;
            });
        $subject = $this->textSubject($recurring, $this->createStub(ActivityService::class));

        // Act
        $followers = $subject->updateTranslation($event, new UserStub(), 'en', metaDescription: 'Board games every Friday', allFollowing: true);

        // Assert
        static::assertSame(3, $followers);
        static::assertSame('Board games every Friday', $follower->getMetaDescription());
        static::assertSame('Follower title', $follower->getTitle());
        static::assertSame('Follower teaser', $follower->getTeaser());
    }

    private function translation(string $locale, string $title, string $teaser): EventTranslation
    {
        $translation = new EventTranslation();
        $translation->setLanguage($locale);
        $translation->setTitle($title);
        $translation->setTeaser($teaser);

        return $translation;
    }

    private function textSubject(RecurringService $recurring, ActivityService $activity): EventService
    {
        return new EventService(
            repo: $this->createStub(EventRepository::class),
            em: $this->createStub(EntityManagerInterface::class),
            notificationEventCanceledEmail: $this->createStub(NotificationEventCanceledEmail::class),
            pluginService: $this->createStub(PluginService::class),
            recurringEventService: $recurring,
            itemAssociationService: $this->createStub(AssociationService::class),
            itemTypeRegistry: $this->createStub(TypeRegistry::class),
            plugins: [],
            imageBoxProviders: [],
            commentService: $this->commentService(),
            changeProposals: $this->createStub(ChangeInterface::class),
            ballots: $this->createStub(BallotInterface::class),
            entityActionDispatcher: new EntityActionDispatcher([]),
            activityService: $activity,
            cmsContent: new HtmlSanitizer(new HtmlSanitizerConfig()->allowSafeElements()),
        );
    }

    private function commentService(): CommentService
    {
        $config = new HtmlSanitizerConfig()->allowSafeElements();

        return new CommentService(
            $this->createStub(CommentRepository::class),
            $this->createStub(EntityManagerInterface::class),
            new ContentSanitizer(new HtmlSanitizer($config), new HtmlSanitizer($config)),
            new TargetRegistry([]),
            $this->createStub(AttachmentService::class),
        );
    }
}
