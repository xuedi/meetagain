<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use finfo;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Plugin\Association\Activity\Messages\BooksChanged;
use Plugin\Association\Entity\Booking;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Voucher;
use Plugin\Association\Repository\VoucherRepository;
use Plugin\Association\Security\FinanceCipher;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Translation\TranslatableMessage;

readonly class VoucherService
{
    public const int MAX_BYTES = 10_485_760;
    public const array TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
    private const string DIRECTORY = 'association/vouchers';

    public function __construct(
        private VoucherRepository $vouchers,
        private FinanceCipher $cipher,
        #[Target('privateStorage')]
        private FilesystemOperator $privateStorage,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * @return list<Voucher>
     */
    public function of(Booking $booking): array
    {
        return $this->vouchers->findForBooking($booking);
    }

    /**
     * @return list<Voucher>
     */
    public function all(Organization $organization): array
    {
        return $this->vouchers->findForOrganization($organization);
    }

    /**
     * @param list<int> $bookingIds
     * @return array<int, int>
     */
    public function counts(array $bookingIds): array
    {
        return $this->vouchers->countsByBooking($bookingIds);
    }

    public function find(Organization $organization, int $id): ?Voucher
    {
        return $this->vouchers->findOneOfOrganization($organization, $id);
    }

    public function detectType(string $contents): ?string
    {
        $type = new finfo(FILEINFO_MIME_TYPE)->buffer($contents);

        return is_string($type) && isset(self::TYPES[$type]) ? $type : null;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function violations(string $contents): array
    {
        if ($contents === '' || strlen($contents) > self::MAX_BYTES) {
            return [new TranslatableMessage('association_admin_books.violation_voucher_size', ['%max%' => intdiv(self::MAX_BYTES, 1_048_576)])];
        }
        if ($this->detectType($contents) === null) {
            return [new TranslatableMessage('association_admin_books.violation_voucher_type')];
        }

        return [];
    }

    public function attach(Booking $booking, string $fileName, string $contents, ?User $actor): Voucher
    {
        $voucher = $this->store($booking, $fileName, $contents, (string) $actor?->getName());
        $this->entityManager->flush();
        $this->activity->log(BooksChanged::TYPE, $actor, [
            'change' => BooksChanged::VOUCHER_ADDED,
            'id' => (int) $booking->getId(),
            'voucher' => $booking->getVoucherNumber(),
        ]);

        return $voucher;
    }

    public function store(Booking $booking, string $fileName, string $contents, string $uploadedBy): Voucher
    {
        $type = (string) $this->detectType($contents);
        $key = sprintf('%s/%d/%s.%s', self::DIRECTORY, (int) $booking->getOrganization()->getId(), bin2hex(random_bytes(16)), self::TYPES[$type] ?? 'bin');
        $this->privateStorage->write($key, (string) $this->cipher->encrypt($contents));
        $name = basename(str_replace('\\', '/', $fileName));
        $voucher = new Voucher(
            $booking,
            $name !== '' ? $name : basename($key),
            $type,
            strlen($contents),
            hash('sha256', $contents),
            $key,
            $uploadedBy,
            $this->clock->now(),
        );
        $this->entityManager->persist($voucher);

        return $voucher;
    }

    public function contents(Voucher $voucher): ?string
    {
        try {
            $sealed = $this->privateStorage->read($voucher->getStorageKey());
        } catch (FilesystemException) {
            return null;
        }
        $contents = $this->cipher->decrypt($sealed);

        return $contents !== null && hash('sha256', $contents) === $voucher->getChecksum() ? $contents : null;
    }

    public function mayRemove(Voucher $voucher): bool
    {
        $booking = $voucher->getBooking();

        return !$booking->getOrganization()->isBooksClosedOn($booking->getBookedOn());
    }

    public function remove(Voucher $voucher, ?User $actor): bool
    {
        if (!$this->mayRemove($voucher)) {
            return false;
        }
        $booking = $voucher->getBooking();
        $this->deleteFile($voucher);
        $this->entityManager->remove($voucher);
        $this->entityManager->flush();
        $this->activity->log(BooksChanged::TYPE, $actor, [
            'change' => BooksChanged::VOUCHER_REMOVED,
            'id' => (int) $booking->getId(),
            'voucher' => $booking->getVoucherNumber(),
        ]);

        return true;
    }

    public function deleteFile(Voucher $voucher): void
    {
        try {
            $this->privateStorage->delete($voucher->getStorageKey());
        } catch (FilesystemException) {
            return;
        }
    }

    public function replace(Voucher $voucher, string $contents): void
    {
        $this->privateStorage->write($voucher->getStorageKey(), (string) $this->cipher->encrypt($contents));
        $voucher->replaceContent(hash('sha256', $contents), strlen($contents), (string) ($this->detectType($contents) ?? $voucher->getMimeType()));
    }

    public function sealed(Voucher $voucher): ?string
    {
        try {
            return $this->privateStorage->read($voucher->getStorageKey());
        } catch (FilesystemException) {
            return null;
        }
    }

    public function writeSealed(Voucher $voucher, string $sealed): void
    {
        $this->privateStorage->write($voucher->getStorageKey(), $sealed);
    }
}
