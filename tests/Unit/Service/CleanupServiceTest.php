<?php declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Activity\Messages\Login;
use App\Activity\Messages\LoginMeasuresActivated;
use App\Activity\Messages\Registered;
use App\Entity\Activity;
use App\Entity\Image;
use App\Entity\SupportRequest;
use App\Entity\User;
use App\EntityActionDispatcher;
use App\Enum\EntityAction;
use App\Portability\ExportAction;
use App\Repository\AccessDeniedLogRepository;
use App\Repository\ActivityRepository;
use App\Repository\ImageReportRepository;
use App\Repository\ImageRepository;
use App\Repository\IncidentRepository;
use App\Repository\ItemReportRepository;
use App\Repository\ModerationReportRepository;
use App\Repository\NotFoundLogRepository;
use App\Repository\RateLimitLogRepository;
use App\Repository\SupportRequestRepository;
use App\Repository\UserRepository;
use App\Service\Security\MeasureLogger;
use App\Service\Security\MeasureSettings;
use App\Service\Support\ThreadService;
use App\Service\System\CleanupService;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use Module\Task\Contract\Status;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

class CleanupServiceTest extends TestCase
{
    private function createService(
        ?ImageRepository $imageRepo = null,
        ?UserRepository $userRepo = null,
        ?EntityManagerInterface $entityManager = null,
        ?EntityActionDispatcher $entityActionDispatcher = null,
        ?LoggerInterface $logger = null,
        ?SupportRequestRepository $supportRequestRepo = null,
        ?ThreadService $threadService = null,
        ?ClockInterface $clock = null,
        ?FilesystemOperator $privateStorage = null,
        ?IncidentRepository $incidentRepo = null,
        ?MeasureLogger $measureLogger = null,
        ?MeasureSettings $measureSettings = null,
        ?NotFoundLogRepository $notFoundLogRepo = null,
        ?AccessDeniedLogRepository $accessDeniedLogRepo = null,
        ?RateLimitLogRepository $rateLimitLogRepo = null,
        ?ActivityRepository $activityRepo = null,
        ?ModerationReportRepository $moderationReportRepo = null,
        ?ItemReportRepository $itemReportRepo = null,
        ?ImageReportRepository $imageReportRepo = null,
    ): CleanupService {
        return new CleanupService(
            imageRepo: $imageRepo ?? $this->createStub(ImageRepository::class),
            userRepo: $userRepo ?? $this->createStub(UserRepository::class),
            supportRequestRepo: $supportRequestRepo ?? $this->createStub(SupportRequestRepository::class),
            incidentRepo: $incidentRepo ?? $this->createStub(IncidentRepository::class),
            notFoundLogRepo: $notFoundLogRepo ?? $this->createStub(NotFoundLogRepository::class),
            accessDeniedLogRepo: $accessDeniedLogRepo ?? $this->createStub(AccessDeniedLogRepository::class),
            rateLimitLogRepo: $rateLimitLogRepo ?? $this->createStub(RateLimitLogRepository::class),
            activityRepo: $activityRepo ?? $this->createStub(ActivityRepository::class),
            moderationReportRepo: $moderationReportRepo ?? $this->createStub(ModerationReportRepository::class),
            itemReportRepo: $itemReportRepo ?? $this->createStub(ItemReportRepository::class),
            imageReportRepo: $imageReportRepo ?? $this->createStub(ImageReportRepository::class),
            threadService: $threadService ?? $this->createStub(ThreadService::class),
            measureLogger: $measureLogger ?? $this->createStub(MeasureLogger::class),
            measureSettings: $measureSettings ?? $this->createStub(MeasureSettings::class),
            entityManager: $entityManager ?? $this->createStub(EntityManagerInterface::class),
            entityActionDispatcher: $entityActionDispatcher ?? $this->createStub(EntityActionDispatcher::class),
            clock: $clock ?? new MockClock('2026-08-19 12:00:00', 'UTC'),
            logger: $logger ?? $this->createStub(LoggerInterface::class),
            privateStorage: $privateStorage ?? new Filesystem(new InMemoryFilesystemAdapter()),
        );
    }

    public function testRemoveExpiredIncidentsDeletesIncidentsEndedMoreThanHalfAYearAgo(): void
    {
        // Arrange
        $incidentRepo = $this->createMock(IncidentRepository::class);
        $incidentRepo
            ->expects($this->once())
            ->method('deleteEndedBefore')
            ->with(new DateTimeImmutable('2026-02-20 12:00:00', new DateTimeZone('UTC')))
            ->willReturn(4);
        $subject = $this->createService(incidentRepo: $incidentRepo);

        // Act
        $deleted = $subject->removeExpiredIncidents();

        // Assert
        static::assertSame(4, $deleted);
    }

    public function testRemoveExpiredRequestLogsCutsEveryLogAtNinetyDays(): void
    {
        // Arrange
        $cutoff = new DateTimeImmutable('2026-05-21 12:00:00', new DateTimeZone('UTC'));
        $notFoundLogRepo = $this->createMock(NotFoundLogRepository::class);
        $notFoundLogRepo->expects($this->once())->method('deleteUnlinkedBefore')->with($cutoff)->willReturn(7);
        $accessDeniedLogRepo = $this->createMock(AccessDeniedLogRepository::class);
        $accessDeniedLogRepo->expects($this->once())->method('deleteUnlinkedBefore')->with($cutoff)->willReturn(2);
        $rateLimitLogRepo = $this->createMock(RateLimitLogRepository::class);
        $rateLimitLogRepo->expects($this->once())->method('deleteBefore')->with($cutoff)->willReturn(1);
        $subject = $this->createService(notFoundLogRepo: $notFoundLogRepo, accessDeniedLogRepo: $accessDeniedLogRepo, rateLimitLogRepo: $rateLimitLogRepo);

        // Act
        $deleted = $subject->removeExpiredRequestLogs();

        // Assert
        static::assertSame(['not_found' => 7, 'access_denied' => 2, 'rate_limit' => 1], $deleted);
    }

    public function testRemoveStaleImportArchivesDeletesUploadsWaitingLongerThanADay(): void
    {
        // Arrange
        $now = new DateTimeImmutable('2026-08-19 12:00:00', new DateTimeZone('UTC'));
        $storage = new Filesystem(new InMemoryFilesystemAdapter());
        $storage->write('import/archive/stale.zip', 'zip', ['timestamp' => $now->modify('-25 hours')->getTimestamp()]);
        $storage->write('import/archive/fresh.zip', 'zip', ['timestamp' => $now->modify('-1 hour')->getTimestamp()]);
        $storage->write('invoices/2026/INV-1.pdf', 'pdf', ['timestamp' => $now->modify('-1 year')->getTimestamp()]);

        $subject = $this->createService(privateStorage: $storage);

        // Act
        $count = $subject->removeStaleImportArchives();

        // Assert
        static::assertSame(1, $count);
        static::assertFalse($storage->fileExists('import/archive/stale.zip'));
        static::assertTrue($storage->fileExists('import/archive/fresh.zip'));
        static::assertTrue($storage->fileExists('invoices/2026/INV-1.pdf'));
    }

    public function testRemoveStaleExportArchivesDeletesEveryArchiveOlderThanADay(): void
    {
        // Arrange
        $now = new DateTimeImmutable('2026-08-19 12:00:00', new DateTimeZone('UTC'));
        $storage = new Filesystem(new InMemoryFilesystemAdapter());
        $storage->write(ExportAction::ARCHIVE, 'zip', ['timestamp' => $now->modify('-25 hours')->getTimestamp()]);
        $storage->write(ExportAction::DIRECTORY . '/other-7.zip', 'zip', ['timestamp' => $now->modify('-25 hours')->getTimestamp()]);
        $storage->write(ExportAction::DIRECTORY . '/other-8.zip', 'zip', ['timestamp' => $now->modify('-1 hour')->getTimestamp()]);
        $subject = $this->createService(privateStorage: $storage);

        // Act
        $count = $subject->removeStaleExportArchives();

        // Assert
        static::assertSame(2, $count);
        static::assertFalse($storage->fileExists(ExportAction::ARCHIVE));
        static::assertFalse($storage->fileExists(ExportAction::DIRECTORY . '/other-7.zip'));
        static::assertTrue($storage->fileExists(ExportAction::DIRECTORY . '/other-8.zip'));
    }

    public function testRemoveStaleExportArchivesKeepsAFreshArchive(): void
    {
        // Arrange
        $now = new DateTimeImmutable('2026-08-19 12:00:00', new DateTimeZone('UTC'));
        $storage = new Filesystem(new InMemoryFilesystemAdapter());
        $storage->write(ExportAction::ARCHIVE, 'zip', ['timestamp' => $now->modify('-1 hour')->getTimestamp()]);
        $subject = $this->createService(privateStorage: $storage);

        // Act
        $count = $subject->removeStaleExportArchives();

        // Assert
        static::assertSame(0, $count);
        static::assertTrue($storage->fileExists(ExportAction::ARCHIVE));
    }

    public function testRemoveStaleExportArchivesWithoutAnArchiveDoesNothing(): void
    {
        // Arrange
        $subject = $this->createService();

        // Act
        $count = $subject->removeStaleExportArchives();

        // Assert
        static::assertSame(0, $count);
    }

    public function testRemoveExpiredActivityDataCutsEachTypeAtItsOwnRetention(): void
    {
        // Arrange
        $utc = new DateTimeZone('UTC');
        $activityRepo = $this->createMock(ActivityRepository::class);
        $activityRepo
            ->expects($this->exactly(2))
            ->method('blankMetaBefore')
            ->willReturnCallback(static fn(string $type, array $keys, DateTimeImmutable $cutoff): int => match ([$type, $keys, $cutoff->format('Y-m-d')]) {
                [Registered::TYPE, ['ip', 'user_agent'], '2026-05-21'] => 3,
                [LoginMeasuresActivated::TYPE, ['ip'], '2026-08-05'] => 1,
            });
        $activityRepo
            ->expects($this->once())
            ->method('deleteOfTypeBefore')
            ->with(Login::TYPE, new DateTimeImmutable('2025-07-15 12:00:00', $utc))
            ->willReturn(8);
        $measureSettings = $this->createStub(MeasureSettings::class);
        $measureSettings->method('logRetentionDays')->willReturn(14);
        $subject = $this->createService(measureSettings: $measureSettings, activityRepo: $activityRepo);

        // Act
        $counts = $subject->removeExpiredActivityData();

        // Assert
        static::assertSame(['registration_meta' => 3, 'logins' => 8, 'login_measure_ips' => 1], $counts);
    }

    public function testAnonymiseResolvedReportsCutsEveryReportKindAtHalfAYear(): void
    {
        // Arrange
        $cutoff = new DateTimeImmutable('2026-02-20 12:00:00', new DateTimeZone('UTC'));
        $moderation = $this->createMock(ModerationReportRepository::class);
        $moderation->expects($this->once())->method('anonymiseResolvedBefore')->with($cutoff)->willReturn(1);
        $item = $this->createMock(ItemReportRepository::class);
        $item->expects($this->once())->method('anonymiseResolvedBefore')->with($cutoff)->willReturn(2);
        $image = $this->createMock(ImageReportRepository::class);
        $image->expects($this->once())->method('anonymiseResolvedBefore')->with($cutoff)->willReturn(4);
        $subject = $this->createService(moderationReportRepo: $moderation, itemReportRepo: $item, imageReportRepo: $image);

        // Act
        $anonymised = $subject->anonymiseResolvedReports();

        // Assert
        static::assertSame(7, $anonymised);
    }

    public function testRemoveImageCacheUpdatesOldImagesAndPersists(): void
    {
        // Arrange
        $imageMockA = $this->createMock(Image::class);
        $imageMockA->expects($this->once())->method('setUpdatedAt');

        $imageMockB = $this->createMock(Image::class);
        $imageMockB->expects($this->once())->method('setUpdatedAt');

        // Arrange
        $imageRepoMock = $this->createMock(ImageRepository::class);
        $imageRepoMock->expects($this->once())->method('getOldImageUpdates')->willReturn([$imageMockA, $imageMockB]);

        // Arrange
        $entityManagerMock = $this->createMock(EntityManagerInterface::class);
        $entityManagerMock->expects($this->exactly(2))->method('persist');
        $entityManagerMock->expects($this->once())->method('flush');

        $subject = $this->createService(imageRepo: $imageRepoMock, entityManager: $entityManagerMock);

        // Act
        $subject->removeImageCache();
    }

    public function testRemoveGhostedRegistrationsDeletesUsersAndActivities(): void
    {
        // Arrange
        $activityStub = $this->createStub(Activity::class);

        // Arrange
        $userMock = $this->createMock(User::class);
        $userMock->method('getId')->willReturn(42);
        $userMock
            ->expects($this->once())
            ->method('getActivities')
            ->willReturn(new ArrayCollection([$activityStub]));

        // Arrange
        $userRepoMock = $this->createMock(UserRepository::class);
        $userRepoMock
            ->expects($this->once())
            ->method('getOldRegistrations')
            ->with(new DateTimeImmutable('2026-08-09 12:00:00', new DateTimeZone('UTC')), new DateTimeImmutable('2026-08-14 12:00:00', new DateTimeZone('UTC')))
            ->willReturn(new ArrayCollection([$userMock]));

        // Arrange
        $entityManagerMock = $this->createMock(EntityManagerInterface::class);
        $entityManagerMock->expects($this->exactly(2))->method('remove');
        $entityManagerMock->expects($this->once())->method('flush');

        $subject = $this->createService(userRepo: $userRepoMock, entityManager: $entityManagerMock);

        // Act
        $subject->removeGhostedRegistrations();
    }

    public function testTheGraceAfterTheNewestLinkAddsUpToTheRegistrationLifetime(): void
    {
        // Arrange
        $registeredAt = new DateTimeImmutable('2026-08-19 12:00:00');

        // Act
        $firstLinkExpiresAt = $registeredAt->modify(User::CONFIRMATION_LINK_LIFETIME);

        // Assert
        static::assertEquals(
            $registeredAt->modify(sprintf('+%d days', CleanupService::GHOSTED_REGISTRATION_DAYS)),
            $firstLinkExpiresAt->modify(sprintf('+%d days', CleanupService::GHOSTED_LINK_GRACE_DAYS)),
        );
    }

    public function testAnUnconfirmedAccountWithoutALinkExpiryIsDeletedByItsRegistrationDate(): void
    {
        // Arrange
        $user = new User();
        $user->setCreatedAt(new DateTimeImmutable('2026-08-01 12:00:00'));

        // Act
        $deletionAt = $this->createService()->ghostedRegistrationDeletionAt($user);

        // Assert
        static::assertEquals(new DateTimeImmutable('2026-08-11 12:00:00'), $deletionAt);
    }

    public function testAResentLinkPushesTheDeletionPastTheRegistrationDate(): void
    {
        // Arrange
        $user = new User();
        $user->setCreatedAt(new DateTimeImmutable('2026-06-01 12:00:00'));
        $user->setRegcodeExpiresAt(new DateTimeImmutable('2026-08-24 12:00:00'));

        // Act
        $deletionAt = $this->createService()->ghostedRegistrationDeletionAt($user);

        // Assert
        static::assertEquals(new DateTimeImmutable('2026-08-29 12:00:00'), $deletionAt);
    }

    public function testAShortResetLinkNeverDeletesBeforeTheRegistrationLifetime(): void
    {
        // Arrange
        $user = new User();
        $user->setCreatedAt(new DateTimeImmutable('2026-08-19 12:00:00'));
        $user->setRegcodeExpiresAt(new DateTimeImmutable('2026-08-20 12:00:00'));

        // Act
        $deletionAt = $this->createService()->ghostedRegistrationDeletionAt($user);

        // Assert
        static::assertEquals(new DateTimeImmutable('2026-08-29 12:00:00'), $deletionAt);
    }

    public function testAutoResolveStaleSupportThreadsResolvesAfterOneHundredEightyDays(): void
    {
        // Arrange
        $stale = new SupportRequest();

        $supportRepoMock = $this->createMock(SupportRequestRepository::class);
        $supportRepoMock
            ->expects($this->once())
            ->method('findStaleUnresolved')
            ->with(new DateTimeImmutable('2026-02-20 12:00:00', new DateTimeZone('UTC')))
            ->willReturn([$stale]);

        $threadService = $this->createMock(ThreadService::class);
        $threadService->expects($this->once())->method('resolve')->with($stale);

        $subject = $this->createService(supportRequestRepo: $supportRepoMock, threadService: $threadService);

        // Act
        $count = $subject->autoResolveStaleSupportThreads();

        // Assert
        static::assertSame(1, $count);
    }

    public function testDeleteResolvedSupportRequestsDeletesAfterSixtyDaysAndTellsThePlugins(): void
    {
        // Arrange
        $supportRepoMock = $this->createMock(SupportRequestRepository::class);
        $supportRepoMock
            ->expects($this->once())
            ->method('deleteResolvedBefore')
            ->with(new DateTimeImmutable('2026-06-20 12:00:00', new DateTimeZone('UTC')))
            ->willReturn([11, 12]);

        $dispatched = [];
        $dispatcherMock = $this->createMock(EntityActionDispatcher::class);
        $dispatcherMock
            ->expects($this->exactly(2))
            ->method('dispatch')
            ->willReturnCallback(static function (EntityAction $action, int $id) use (&$dispatched): void {
                $dispatched[] = [$action, $id];
            });

        $subject = $this->createService(entityActionDispatcher: $dispatcherMock, supportRequestRepo: $supportRepoMock);

        // Act
        $count = $subject->deleteResolvedSupportRequests();

        // Assert
        static::assertSame(2, $count);
        static::assertSame(
            [
                [EntityAction::DeleteSupportRequest, 11],
                [EntityAction::DeleteSupportRequest, 12],
            ],
            $dispatched,
        );
    }

    public function testExpireSupportEmailVerificationsClearsTokensPastTheirExpiry(): void
    {
        // Arrange
        $expired = new SupportRequest();

        $supportRepoMock = $this->createMock(SupportRequestRepository::class);
        $supportRepoMock
            ->expects($this->once())
            ->method('findExpiredEmailVerifications')
            ->with(new DateTimeImmutable('2026-08-19 12:00:00', new DateTimeZone('UTC')))
            ->willReturn([$expired]);

        $threadService = $this->createMock(ThreadService::class);
        $threadService->expects($this->once())->method('clearEmailVerification')->with($expired);

        $subject = $this->createService(supportRequestRepo: $supportRepoMock, threadService: $threadService);

        // Act
        $count = $subject->expireSupportEmailVerifications();

        // Assert
        static::assertSame(1, $count);
    }

    public function testRemoveExpiredSecurityMeasureLogsPurgesBeyondTheConfiguredRetention(): void
    {
        // Arrange
        $measureSettings = $this->createStub(MeasureSettings::class);
        $measureSettings->method('logRetentionDays')->willReturn(14);
        $measureLogger = $this->createMock(MeasureLogger::class);
        $measureLogger->expects($this->once())->method('purgeOlderThan')->with(14)->willReturn(7);
        $subject = $this->createService(measureLogger: $measureLogger, measureSettings: $measureSettings);

        // Act
        $count = $subject->removeExpiredSecurityMeasureLogs();

        // Assert
        static::assertSame(7, $count);
    }

    public function testRunCronTaskReportsTheCountOfEveryCleanupStep(): void
    {
        // Arrange
        $imageRepo = $this->createStub(ImageRepository::class);
        $imageRepo->method('getOldImageUpdates')->willReturn([$this->createStub(Image::class), $this->createStub(Image::class)]);
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(42);
        $user->method('getActivities')->willReturn(new ArrayCollection());
        $userRepo = $this->createStub(UserRepository::class);
        $userRepo->method('getOldRegistrations')->willReturn([$user]);
        $supportRepo = $this->createStub(SupportRequestRepository::class);
        $supportRepo->method('findStaleUnresolved')->willReturn([new SupportRequest(), new SupportRequest(), new SupportRequest()]);
        $supportRepo->method('findExpiredEmailVerifications')->willReturn([]);
        $supportRepo->method('deleteResolvedBefore')->willReturn([5]);
        $measureLogger = $this->createStub(MeasureLogger::class);
        $measureLogger->method('purgeOlderThan')->willReturn(5);
        $incidentRepo = $this->createStub(IncidentRepository::class);
        $incidentRepo->method('deleteEndedBefore')->willReturn(6);
        $notFoundLogRepo = $this->createStub(NotFoundLogRepository::class);
        $notFoundLogRepo->method('deleteUnlinkedBefore')->willReturn(7);
        $activityRepo = $this->createStub(ActivityRepository::class);
        $activityRepo->method('blankMetaBefore')->willReturn(2);
        $activityRepo->method('deleteOfTypeBefore')->willReturn(9);
        $imageReportRepo = $this->createStub(ImageReportRepository::class);
        $imageReportRepo->method('anonymiseResolvedBefore')->willReturn(4);
        $subject = $this->createService(
            imageRepo: $imageRepo,
            userRepo: $userRepo,
            supportRequestRepo: $supportRepo,
            incidentRepo: $incidentRepo,
            measureLogger: $measureLogger,
            notFoundLogRepo: $notFoundLogRepo,
            activityRepo: $activityRepo,
            imageReportRepo: $imageReportRepo,
        );

        // Act
        $result = $subject->run();

        // Assert
        static::assertSame(Status::ok, $result->status);
        static::assertSame(
            'image_cache: 2, registrations: 1, support_threads_auto_resolved: 3, support_requests_deleted: 1, support_email_verifications_expired: 0, import_archives: 0, export_archives: 0, security_measure_logs: 5, security_incidents: 6, not_found_logs: 7, access_denied_logs: 0, rate_limit_logs: 0, registration_meta_blanked: 2, logins: 9, login_measure_ips_blanked: 2, reports_anonymised: 4',
            $result->message,
        );
    }

    public function testRunCronTaskReportsAnExceptionWhenACleanupStepFails(): void
    {
        // Arrange
        $imageRepo = $this->createStub(ImageRepository::class);
        $imageRepo->method('getOldImageUpdates')->willThrowException(new RuntimeException('database gone'));
        $subject = $this->createService(imageRepo: $imageRepo);

        // Act
        $result = $subject->run();

        // Assert
        static::assertSame(Status::exception, $result->status);
        static::assertSame('database gone', $result->message);
    }
}
