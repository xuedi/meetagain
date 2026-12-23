<?php declare(strict_types=1);

namespace Module\Task\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Module\Task\Contract\Status;
use Module\Task\Contract\TriggerInterface;
use Module\Task\Internal\Repository\RunRepository;
use Module\Task\Internal\Runner;
use Module\Task\Internal\ScheduleProvider;
use Module\Task\Tests\Stub\Task;
use Module\Task\Tests\Stub\WakeableTask;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Lock\LockFactory;

final class RunTest extends KernelTestCase
{
    public function testARunIsWrittenToTheRunLog(): void
    {
        // Arrange
        self::bootKernel();
        $container = self::getContainer();

        // Act
        $container->get(Runner::class)->run(Task::IDENTIFIER);

        // Assert
        $latest = $container->get(RunRepository::class)->findLatestPerIdentifier();
        self::assertArrayHasKey(Task::IDENTIFIER, $latest);
        self::assertSame(Status::ok, $latest[Task::IDENTIFIER]->getStatus());
        self::assertSame('run 1', $latest[Task::IDENTIFIER]->getMessage());
    }

    public function testARunIsRecordedAfterTheTaskClosedTheEntityManager(): void
    {
        // Arrange
        self::bootKernel();
        $container = self::getContainer();
        $container->get(EntityManagerInterface::class)->close();
        $container->get(Task::class)->failWith = 'flush broke';

        // Act
        $container->get(Runner::class)->run(Task::IDENTIFIER);

        // Assert
        $latest = $container->get(RunRepository::class)->findLatestPerIdentifier()[Task::IDENTIFIER];
        self::assertSame(Status::exception, $latest->getStatus());
        self::assertSame('flush broke', $latest->getMessage());
    }

    public function testTheLatestRunPerTaskWins(): void
    {
        // Arrange
        self::bootKernel();
        $container = self::getContainer();
        $runner = $container->get(Runner::class);
        $runner->run(Task::IDENTIFIER);
        $container->get(Task::class)->failWith = 'second run broke';

        // Act
        $runner->run(Task::IDENTIFIER);

        // Assert
        $latest = $container->get(RunRepository::class)->findLatestPerIdentifier()[Task::IDENTIFIER];
        self::assertSame(Status::exception, $latest->getStatus());
        self::assertSame('second run broke', $latest->getMessage());
    }

    public function testEveryRegisteredTaskIsOnTheSchedule(): void
    {
        // Arrange
        self::bootKernel();

        // Act
        $recurring = self::getContainer()->get(ScheduleProvider::class)->getSchedule()->getRecurringMessages();

        // Assert
        $triggers = array_map(static fn($message): string => (string) $message->getTrigger(), array_values($recurring));
        self::assertContains('*/5 * * * *', $triggers);
    }

    public function testTheListCommandShowsTheModeAndTheAlarmAsTheNextRun(): void
    {
        // Arrange
        $kernel = self::bootKernel();
        $alarm = new DateTimeImmutable('+1 minute');
        self::getContainer()->get(TriggerInterface::class)->wakeAt(WakeableTask::WAKEABLE, $alarm);
        $tester = new CommandTester(new Application($kernel)->find('app:task:list'));

        // Act
        $tester->execute([]);

        // Assert
        $next = preg_quote($alarm->format('Y-m-d H:i'), '/');
        self::assertMatchesRegularExpression('/stub-wakeable .*\| when due \| ' . $next . '/', $tester->getDisplay());
        self::assertMatchesRegularExpression('/stub-task .*\| schedule /', $tester->getDisplay());
    }

    public function testTheRunCommandSaysWhenAnotherRunIsUnderWay(): void
    {
        // Arrange
        $kernel = self::bootKernel();
        $lock = self::getContainer()
            ->get(LockFactory::class)
            ->createLock(Runner::LOCK_PREFIX . Task::IDENTIFIER, 30);
        $lock->acquire();
        $tester = new CommandTester(new Application($kernel)->find('app:task:run'));

        // Act
        $tester->execute(['identifier' => Task::IDENTIFIER]);
        $lock->release();

        // Assert
        self::assertStringContainsString('still under way', $tester->getDisplay());
        self::assertArrayNotHasKey(Task::IDENTIFIER, self::getContainer()->get(RunRepository::class)->findLatestPerIdentifier());
    }

    public function testTheRunCommandReportsTheResult(): void
    {
        // Arrange
        $kernel = self::bootKernel();
        $tester = new CommandTester(new Application($kernel)->find('app:task:run'));

        // Act
        $exitCode = $tester->execute(['identifier' => Task::IDENTIFIER]);

        // Assert
        self::assertSame(0, $exitCode);
        self::assertStringContainsString('ok: run 1', $tester->getDisplay());
    }
}
