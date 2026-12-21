<?php declare(strict_types=1);

namespace App\Service\System;

use App\Activity\Messages\Login;
use App\Activity\Messages\LoginMeasuresActivated;
use App\Activity\Messages\Registered;
use App\Entity\User;
use App\EntityActionDispatcher;
use App\Enum\EntityAction;
use App\Portability\ExportAction;
use App\Portability\Importer;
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
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemOperator;
use Module\Task\Contract\Cadence;
use Module\Task\Contract\Result;
use Module\Task\Contract\Status;
use Module\Task\Contract\TaskInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Throwable;

readonly class CleanupService implements TaskInterface
{
    public const int SUPPORT_THREAD_STALE_DAYS = 180;
    public const int RESOLVED_SUPPORT_REQUEST_RETENTION_DAYS = 60;
    public const int GHOSTED_REGISTRATION_DAYS = 10;
    public const int GHOSTED_LINK_GRACE_DAYS = 5;
    public const int PENDING_IMPORT_MAX_HOURS = 24;
    public const int EXPORT_MAX_HOURS = 24;
    public const int INCIDENT_RETENTION_DAYS = 180;
    public const int REQUEST_LOG_RETENTION_DAYS = 90;
    public const int IMAGE_CACHE_BUST_DAYS = 30;
    public const int REGISTRATION_IP_RETENTION_DAYS = 90;
    public const int LOGIN_ACTIVITY_RETENTION_DAYS = 400;
    public const int RESOLVED_REPORT_RETENTION_DAYS = 180;

    public function __construct(
        private ImageRepository $imageRepo,
        private UserRepository $userRepo,
        private SupportRequestRepository $supportRequestRepo,
        private IncidentRepository $incidentRepo,
        private NotFoundLogRepository $notFoundLogRepo,
        private AccessDeniedLogRepository $accessDeniedLogRepo,
        private RateLimitLogRepository $rateLimitLogRepo,
        private ActivityRepository $activityRepo,
        private ModerationReportRepository $moderationReportRepo,
        private ItemReportRepository $itemReportRepo,
        private ImageReportRepository $imageReportRepo,
        private ThreadService $threadService,
        private MeasureLogger $measureLogger,
        private MeasureSettings $measureSettings,
        private EntityManagerInterface $entityManager,
        private EntityActionDispatcher $entityActionDispatcher,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Target('privateStorage')]
        private FilesystemOperator $privateStorage,
    ) {}

    public function getIdentifier(): string
    {
        return 'cleanup';
    }

    public function getCadence(): Cadence
    {
        return new Cadence('5 * * * *', jitterSeconds: 600, offloaded: true);
    }

    public function getDescription(): string
    {
        return sprintf(
            'Hourly housekeeping. It drops the cache-busting version from image URLs whose image last changed more than %d days ago, deletes unconfirmed registrations once they are %d days old and their newest confirmation link expired more than %d days ago, resolves support threads without activity for %d days, deletes support requests resolved more than %d days ago with their messages, clears expired support email verifications, deletes uploaded import archives left unimported for %d hours and every export archive older than %d hours, purges security measure logs past their retention and security incidents that ended more than %d days ago, and deletes 404, access-denied and rate-limit log rows older than %d days - a 404 or access-denied row kept as evidence of an incident stays until that incident is purged. It blanks the IP address and user agent recorded with a registration after %d days and the IP address of a login-measures activity once the security measure log retention has passed, deletes login activities older than %d days, and removes the reporter, the reporter contact and the free text from moderation, item and image reports resolved more than %d days ago, keeping the reported author, the reason, the status and the dates. The run message counts each step.',
            self::IMAGE_CACHE_BUST_DAYS,
            self::GHOSTED_REGISTRATION_DAYS,
            self::GHOSTED_LINK_GRACE_DAYS,
            self::SUPPORT_THREAD_STALE_DAYS,
            self::RESOLVED_SUPPORT_REQUEST_RETENTION_DAYS,
            self::PENDING_IMPORT_MAX_HOURS,
            self::EXPORT_MAX_HOURS,
            self::INCIDENT_RETENTION_DAYS,
            self::REQUEST_LOG_RETENTION_DAYS,
            self::REGISTRATION_IP_RETENTION_DAYS,
            self::LOGIN_ACTIVITY_RETENTION_DAYS,
            self::RESOLVED_REPORT_RETENTION_DAYS,
        );
    }

    public function run(): Result
    {
        try {
            $imageCount = $this->removeImageCache();
            $this->logger->info('Image cache cleaned', ['count' => $imageCount]);

            $regCount = $this->removeGhostedRegistrations();
            $this->logger->info('Ghosted registrations removed', ['count' => $regCount]);

            $autoResolvedCount = $this->autoResolveStaleSupportThreads();
            $this->logger->info('Stale support threads auto-resolved', ['count' => $autoResolvedCount]);

            $supportDeletedCount = $this->deleteResolvedSupportRequests();
            $this->logger->info('Resolved support requests deleted', ['count' => $supportDeletedCount]);

            $verifyCount = $this->expireSupportEmailVerifications();
            $this->logger->info('Expired support email verifications cleared', ['count' => $verifyCount]);

            $importCount = $this->removeStaleImportArchives();
            $this->logger->info('Stale import archives removed', ['count' => $importCount]);

            $exportCount = $this->removeStaleExportArchives();
            $this->logger->info('Stale export archives removed', ['count' => $exportCount]);

            $measureLogCount = $this->removeExpiredSecurityMeasureLogs();
            $this->logger->info('Expired security measure logs removed', ['count' => $measureLogCount]);

            $incidentCount = $this->removeExpiredIncidents();
            $this->logger->info('Expired security incidents removed', ['count' => $incidentCount]);

            $requestLogCounts = $this->removeExpiredRequestLogs();
            $this->logger->info('Expired request logs removed', $requestLogCounts);

            $activityCounts = $this->removeExpiredActivityData();
            $this->logger->info('Expired activity data removed', $activityCounts);

            $reportCount = $this->anonymiseResolvedReports();
            $this->logger->info('Resolved reports anonymised', ['count' => $reportCount]);

            $message = sprintf(
                'image_cache: %d, registrations: %d, support_threads_auto_resolved: %d, support_requests_deleted: %d, support_email_verifications_expired: %d, import_archives: %d, export_archives: %d, security_measure_logs: %d, security_incidents: %d, not_found_logs: %d, access_denied_logs: %d, rate_limit_logs: %d, registration_meta_blanked: %d, logins: %d, login_measure_ips_blanked: %d, reports_anonymised: %d',
                $imageCount,
                $regCount,
                $autoResolvedCount,
                $supportDeletedCount,
                $verifyCount,
                $importCount,
                $exportCount,
                $measureLogCount,
                $incidentCount,
                $requestLogCounts['not_found'],
                $requestLogCounts['access_denied'],
                $requestLogCounts['rate_limit'],
                $activityCounts['registration_meta'],
                $activityCounts['logins'],
                $activityCounts['login_measure_ips'],
                $reportCount,
            );

            return new Result(Status::ok, $message);
        } catch (Throwable $e) {
            return new Result(Status::exception, $e->getMessage());
        }
    }

    public function removeExpiredSecurityMeasureLogs(): int
    {
        return $this->measureLogger->purgeOlderThan($this->measureSettings->logRetentionDays());
    }

    public function removeExpiredIncidents(): int
    {
        return $this->incidentRepo->deleteEndedBefore($this->clock->now()->modify(sprintf('-%d days', self::INCIDENT_RETENTION_DAYS)));
    }

    /**
     * @return array{not_found: int, access_denied: int, rate_limit: int}
     */
    public function removeExpiredRequestLogs(): array
    {
        $cutoff = $this->clock->now()->modify(sprintf('-%d days', self::REQUEST_LOG_RETENTION_DAYS));

        return [
            'not_found' => $this->notFoundLogRepo->deleteUnlinkedBefore($cutoff),
            'access_denied' => $this->accessDeniedLogRepo->deleteUnlinkedBefore($cutoff),
            'rate_limit' => $this->rateLimitLogRepo->deleteBefore($cutoff),
        ];
    }

    /**
     * @return array{registration_meta: int, logins: int, login_measure_ips: int}
     */
    public function removeExpiredActivityData(): array
    {
        $now = $this->clock->now();

        return [
            'registration_meta' => $this->activityRepo->blankMetaBefore(
                Registered::TYPE,
                ['ip', 'user_agent'],
                $this->daysBefore($now, self::REGISTRATION_IP_RETENTION_DAYS),
            ),
            'logins' => $this->activityRepo->deleteOfTypeBefore(Login::TYPE, $this->daysBefore($now, self::LOGIN_ACTIVITY_RETENTION_DAYS)),
            'login_measure_ips' => $this->activityRepo->blankMetaBefore(
                LoginMeasuresActivated::TYPE,
                ['ip'],
                $this->daysBefore($now, $this->measureSettings->logRetentionDays()),
            ),
        ];
    }

    public function anonymiseResolvedReports(): int
    {
        $cutoff = $this->daysBefore($this->clock->now(), self::RESOLVED_REPORT_RETENTION_DAYS);

        return (
            $this->moderationReportRepo->anonymiseResolvedBefore($cutoff)
            + $this->itemReportRepo->anonymiseResolvedBefore($cutoff)
            + $this->imageReportRepo->anonymiseResolvedBefore($cutoff)
        );
    }

    public function removeImageCache(): int
    {
        $count = 0;
        $images = $this->imageRepo->getOldImageUpdates(self::IMAGE_CACHE_BUST_DAYS);
        foreach ($images as $image) {
            $image->setUpdatedAt(null);
            $this->entityManager->persist($image);
            $count++;
        }
        $this->entityManager->flush();

        return $count;
    }

    public function autoResolveStaleSupportThreads(): int
    {
        $cutoff = $this->clock->now()->modify(sprintf('-%d days', self::SUPPORT_THREAD_STALE_DAYS));

        $count = 0;
        foreach ($this->supportRequestRepo->findStaleUnresolved($cutoff) as $request) {
            $this->threadService->resolve($request);
            $count++;
        }

        return $count;
    }

    public function expireSupportEmailVerifications(): int
    {
        $count = 0;
        foreach ($this->supportRequestRepo->findExpiredEmailVerifications($this->clock->now()) as $request) {
            $this->threadService->clearEmailVerification($request);
            $count++;
        }
        $this->entityManager->flush();

        return $count;
    }

    public function removeStaleExportArchives(): int
    {
        $cutoff = $this->clock->now()->modify(sprintf('-%d hours', self::EXPORT_MAX_HOURS))->getTimestamp();

        $count = 0;
        foreach ($this->privateStorage->listContents(ExportAction::DIRECTORY, false) as $item) {
            if (!$item instanceof FileAttributes || !str_ends_with($item->path(), '.zip')) {
                continue;
            }
            $modifiedAt = $item->lastModified() ?? $this->privateStorage->lastModified($item->path());
            if ($modifiedAt < $cutoff) {
                $this->privateStorage->delete($item->path());
                $count++;
            }
        }

        return $count;
    }

    public function removeStaleImportArchives(): int
    {
        $cutoff = $this->clock->now()->modify(sprintf('-%d hours', self::PENDING_IMPORT_MAX_HOURS))->getTimestamp();

        $count = 0;
        foreach ($this->privateStorage->listContents(Importer::PENDING_DIRECTORY, false) as $item) {
            if (!$item instanceof FileAttributes || !str_ends_with($item->path(), '.zip')) {
                continue;
            }
            $modifiedAt = $item->lastModified() ?? $this->privateStorage->lastModified($item->path());
            if ($modifiedAt < $cutoff) {
                $this->privateStorage->delete($item->path());
                $count++;
            }
        }

        return $count;
    }

    public function deleteResolvedSupportRequests(): int
    {
        $cutoff = $this->clock->now()->modify(sprintf('-%d days', self::RESOLVED_SUPPORT_REQUEST_RETENTION_DAYS));

        $deletedIds = $this->supportRequestRepo->deleteResolvedBefore($cutoff);
        foreach ($deletedIds as $id) {
            $this->entityActionDispatcher->dispatch(EntityAction::DeleteSupportRequest, $id);
        }

        return count($deletedIds);
    }

    public function removeGhostedRegistrations(): int
    {
        $count = 0;
        $now = $this->clock->now();
        $users = $this->userRepo->getOldRegistrations(
            $this->daysBefore($now, self::GHOSTED_REGISTRATION_DAYS),
            $this->daysBefore($now, self::GHOSTED_LINK_GRACE_DAYS),
        );
        foreach ($users as $user) {
            $this->entityActionDispatcher->dispatch(EntityAction::EraseUser, (int) $user->getId());
            $activities = $user->getActivities();
            foreach ($activities as $activity) {
                $this->entityManager->remove($activity);
            }
            $this->entityManager->remove($user);
            $count++;
        }
        $this->entityManager->flush();

        return $count;
    }

    public function ghostedRegistrationDeletionAt(User $user): ?DateTimeImmutable
    {
        $byRegistration = $user->getCreatedAt()?->modify(sprintf('+%d days', self::GHOSTED_REGISTRATION_DAYS));
        $byLink = $user->getRegcodeExpiresAt()?->modify(sprintf('+%d days', self::GHOSTED_LINK_GRACE_DAYS));
        if ($byRegistration === null || $byLink === null) {
            return $byRegistration ?? $byLink;
        }

        return max($byRegistration, $byLink);
    }

    private function daysBefore(DateTimeImmutable $now, int $days): DateTimeImmutable
    {
        return $now->modify(sprintf('-%d days', $days));
    }
}
