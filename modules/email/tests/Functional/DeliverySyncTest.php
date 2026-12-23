<?php declare(strict_types=1);

namespace Module\Email\Tests\Functional;

use App\Service\Config\ConfigService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Module\Email\Contract\DeliveryLogFilter;
use Module\Email\Contract\QueueStatus;
use Module\Email\Internal\Delivery\StatusSyncService;
use Module\Email\Internal\Entity\EmailQueue;
use Module\Email\Tests\Stub\DeliveryProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class DeliverySyncTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private const string NOW = '2026-12-23 12:00:00';

    protected function setUp(): void
    {
        self::bootKernel();
        self::mockTime(new DateTimeImmutable(self::NOW));
        self::getContainer()->get(ConfigService::class)->setBoolean('email_delivery_sync_enabled', true);
    }

    /** @return iterable<string, array{?string, string, string}> */
    public static function answers(): iterable
    {
        yield 'a first answer' => [null, 'delivered', 'delivered'];
        yield 'a first answer without an outcome' => [null, 'queued', 'queued'];
        yield 'queued is asked again' => ['queued', 'delivered', 'delivered'];
        yield 'an open counts as delivered' => [null, 'opened-human', 'delivered'];
        yield 'an open leaves delivered alone' => ['delivered', 'opened-human', 'delivered'];
        yield 'a late bounce replaces delivered' => ['delivered', 'undelivered', 'undelivered'];
    }

    #[DataProvider('answers')]
    public function testTheStoredStatusFollowsTheProvider(?string $stored, string $answer, string $expected): void
    {
        // Arrange
        $id = $this->sentMail('tx-1', '-10 minutes', $stored);
        $this->provider()->statuses = ['tx-1' => $answer];

        // Act
        $this->sync()->run();

        // Assert
        self::assertSame($expected, $this->statusOf($id));
    }

    public function testManyMailsCostOneListRequestFromTheOldestDay(): void
    {
        // Arrange
        $this->sentMail('tx-1', '-2 days');
        $this->sentMail('tx-2', '-1 day');
        $this->sentMail('tx-3', '-1 minute');
        $this->provider()->statuses = ['tx-1' => 'delivered', 'tx-2' => 'undelivered', 'foreign' => 'delivered'];

        // Act
        $result = $this->sync()->syncPending();

        // Assert
        self::assertSame([2, 3], [$result->updated, $result->checked]);
        self::assertSame(
            [[null, '2026-12-21', 500], [['undelivered'], '2026-12-16', 500]],
            array_map(static fn(DeliveryLogFilter $filter): array => [
                $filter->statuses,
                $filter->since?->format('Y-m-d'),
                $filter->size,
            ], $this->provider()->requests),
        );
    }

    public function testAMailWithoutAnAnswerIsGivenUpAndKeepsWhatItHas(): void
    {
        // Arrange
        $id = $this->sentMail('tx-1', '-6 days', 'queued');
        $this->provider()->statuses = ['tx-1' => 'delivered'];

        // Act
        $result = $this->sync()->syncPending();

        // Assert
        self::assertSame(0, $result->checked);
        self::assertSame('queued', $this->statusOf($id));
        self::assertCount(1, $this->provider()->requests);
    }

    public function testAWaitingMailIsAskedAboutAtItsPaceUntilItIsDecided(): void
    {
        // Arrange
        $this->sentMail('tx-1', '-0 minutes');
        $sentAt = new DateTimeImmutable(self::NOW);
        $task = $this->sync();

        // Act
        $steps = [];
        $after = $sentAt;
        while (($next = $task->nextDue($after)) !== null) {
            $steps[] = intdiv($next->getTimestamp() - $sentAt->getTimestamp(), 60);
            $after = $next;
        }
        $this->provider()->statuses = ['tx-1' => 'delivered'];
        $task->run();

        // Assert
        self::assertSame(StatusSyncService::PACE_MINUTES, $steps);
        self::assertNull($task->nextDue($sentAt));
    }

    public function testNothingIsAskedWhileTheSyncIsSwitchedOff(): void
    {
        // Arrange
        $this->sentMail('tx-1', '-1 minute');
        self::getContainer()->get(ConfigService::class)->setBoolean('email_delivery_sync_enabled', false);

        // Act
        $result = $this->sync()->run();
        $next = $this->sync()->nextDue(new DateTimeImmutable(self::NOW));

        // Assert
        self::assertSame('disabled', $result->message);
        self::assertNull($next);
        self::assertSame([], $this->provider()->requests);
    }

    private function sentMail(string $messageId, string $sentAt, ?string $providerStatus = null): int
    {
        $at = new DateTimeImmutable(self::NOW)->modify($sentAt);
        $mail = new EmailQueue()
            ->setSender('sender@module-test.example')
            ->setRecipient('member@module-test.example')
            ->setSubject('Subject')
            ->setLang('en')
            ->setContext([])
            ->setCreatedAt($at)
            ->setProviderDispatchedAt($at)
            ->setStatus(QueueStatus::Sent)
            ->setProviderMessageId($messageId)
            ->setProviderStatus($providerStatus);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($mail);
        $em->flush();
        $em->clear();

        return (int) $mail->getId();
    }

    private function statusOf(int $id): ?string
    {
        return self::getContainer()->get(EntityManagerInterface::class)->find(EmailQueue::class, $id)?->getProviderStatus();
    }

    private function sync(): StatusSyncService
    {
        return self::getContainer()->get(StatusSyncService::class);
    }

    private function provider(): DeliveryProvider
    {
        return self::getContainer()->get(DeliveryProvider::class);
    }
}
