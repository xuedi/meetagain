<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Books;

use App\Activity\ActivityService;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\Booking;
use Plugin\Association\Entity\Category;
use Plugin\Association\Entity\CategoryDirection;
use Plugin\Association\Entity\MoneyAccount;
use Plugin\Association\Entity\MoneyAccountKind;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\BookingRepository;
use Plugin\Association\Repository\ClosingRepository;
use Plugin\Association\Service\BooksService;
use Plugin\Association\Service\CashService;
use Plugin\Association\Service\ClosingService;
use Symfony\Component\Clock\MockClock;

class ClosingChecksumTest extends TestCase
{
    private Organization $organization;
    private MoneyAccount $bank;
    private Category $rent;

    protected function setUp(): void
    {
        $this->organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $this->bank = new MoneyAccount(
            $this->organization,
            MoneyAccountKind::Bank,
            'Bank',
            new DateTimeImmutable('2025-01-01'),
            new DateTimeImmutable('2025-01-01'),
        );
        $this->rent = new Category($this->organization, 'Rent', CategoryDirection::Expense, 'idealistic', new DateTimeImmutable('2025-01-01'));
    }

    public function testTheChecksumIgnoresTheOrderTheBookingsArriveIn(): void
    {
        // Arrange
        $first = $this->booking(1, -48_000, 'Hall Q1');
        $second = $this->booking(2, -48_000, 'Hall Q2');

        // Act
        $forward = $this->service()->checksum('previous', [$first, $second]);
        $backward = $this->service()->checksum('previous', [$second, $first]);

        // Assert
        static::assertSame($forward, $backward);
    }

    public function testAnyChangedFieldOrPredecessorChangesTheChecksum(): void
    {
        // Arrange
        $booking = $this->booking(1, -48_000, 'Hall Q1');
        $sealed = $this->service()->checksum('previous', [$booking]);

        // Act
        $otherPredecessor = $this->service()->checksum('other', [$booking]);
        $booking->setText('Hall Q1, corrected');
        $otherText = $this->service()->checksum('previous', [$booking]);
        $this->rent->setName('Hall rent');
        $renamed = $this->service()->checksum('previous', [$booking]);

        // Assert
        static::assertNotSame($sealed, $otherPredecessor);
        static::assertNotSame($sealed, $otherText);
        static::assertNotSame($otherText, $renamed);
    }

    private function booking(int $sequence, int $amount, string $text): Booking
    {
        $booking = new Booking(
            $this->organization,
            $this->bank,
            new DateTimeImmutable('2025-03-01'),
            $amount,
            2025,
            $sequence,
            'Treasurer',
            new DateTimeImmutable('2025-03-01'),
        );
        $booking->classify($this->rent, null);
        $booking->setText($text);

        return $booking;
    }

    private function service(): ClosingService
    {
        return new ClosingService(
            $this->createStub(ClosingRepository::class),
            $this->createStub(BookingRepository::class),
            $this->createStub(BooksService::class),
            $this->createStub(CashService::class),
            $this->createStub(ActivityService::class),
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(Connection::class),
            new MockClock('2026-01-10'),
        );
    }
}
