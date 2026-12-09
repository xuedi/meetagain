<?php declare(strict_types=1);

namespace Plugin\Association\Books\Exporter;

use DateTimeImmutable;
use Override;
use Plugin\Association\Books\ExporterInterface;
use Plugin\Association\Books\ExportFile;
use Plugin\Association\Entity\Organization;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class Csv implements ExporterInterface
{
    public const string KEY = 'csv';

    public function __construct(
        private TranslatorInterface $translator,
    ) {}

    #[Override]
    public function getKey(): string
    {
        return self::KEY;
    }

    #[Override]
    public function getLabel(): string
    {
        return 'association_admin_exports.exporter_csv';
    }

    #[Override]
    public function refusals(Organization $organization, DateTimeImmutable $from, DateTimeImmutable $through, array $bookings): array
    {
        return [];
    }

    #[Override]
    public function export(Organization $organization, DateTimeImmutable $from, DateTimeImmutable $through, array $bookings, bool $fixed): ExportFile
    {
        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            return new ExportFile('books.csv', 'text/csv', '');
        }
        $columns = [
            'voucher',
            'booked_on',
            'account',
            'account_number',
            'amount',
            'currency',
            'category',
            'category_number',
            'sphere',
            'text',
            'counterparty',
            'reverses',
            'transfer',
        ];
        fputcsv($stream, array_map(fn(string $column): string => $this->translator->trans('association_admin_exports.csv_' . $column), $columns), ';', '"', '');
        foreach ($bookings as $booking) {
            fputcsv(
                $stream,
                [
                    $booking->getVoucherNumber(),
                    $booking->getBookedOn()->format('Y-m-d'),
                    $booking->getAccount()->getName(),
                    (string) $booking->getAccount()->getExportAccount(),
                    number_format($booking->getAmount() / 100, 2, '.', ''),
                    $booking->getCurrency(),
                    (string) $booking->getCategory()?->getName(),
                    (string) $booking->getCategory()?->getExportAccount(),
                    $booking->getSphere() === null ? '' : $this->translator->trans('association_admin_books.sphere_' . $booking->getSphere()),
                    $booking->getText(),
                    (string) $booking->getCounterparty(),
                    (string) $booking->getReverses()?->getVoucherNumber(),
                    (string) $booking->getTransfer()?->getVoucherNumber(),
                ],
                ';',
                '"',
                '',
            );
        }
        rewind($stream);
        $contents = (string) stream_get_contents($stream);
        fclose($stream);

        return new ExportFile(sprintf('books_%s_%s.csv', $from->format('Ymd'), $through->format('Ymd')), 'text/csv; charset=UTF-8', "\u{FEFF}" . $contents);
    }
}
