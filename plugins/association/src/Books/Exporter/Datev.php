<?php declare(strict_types=1);

namespace Plugin\Association\Books\Exporter;

use DateTimeImmutable;
use Override;
use Plugin\Association\Books\ExporterInterface;
use Plugin\Association\Books\ExportFile;
use Plugin\Association\Entity\Booking;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Service\ChartService;
use Plugin\Association\Service\VoucherService;
use RuntimeException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use XMLWriter;
use ZipArchive;

final readonly class Datev implements ExporterInterface
{
    public const string KEY = 'datev';
    public const int VERSION = 700;
    public const int CATEGORY = 21;
    public const string FORMAT = 'Buchungsstapel';
    public const int FORMAT_VERSION = 13;
    public const string BATCH_FILE = 'EXTF_Buchungsstapel.csv';
    public const string DOCUMENT_FILE = 'document.xml';
    public const string DOCUMENT_NAMESPACE = 'http://xml.datev.de/bedi/tps/document/v06.0';
    private const string GUID_NAMESPACE = '6f1a3c2e-5b0d-4c8e-9a7f-2d4e8b1c0a93';
    private const int TEXT_LENGTH = 60;

    public const array COLUMNS = [
        'Umsatz (ohne Soll/Haben-Kz)',
        'Soll/Haben-Kennzeichen',
        'WKZ Umsatz',
        'Kurs',
        'Basis-Umsatz',
        'WKZ Basis-Umsatz',
        'Konto',
        'Gegenkonto (ohne BU-Schlüssel)',
        'BU-Schlüssel',
        'Belegdatum',
        'Belegfeld 1',
        'Belegfeld 2',
        'Skonto',
        'Buchungstext',
        'Postensperre',
        'Diverse Adressnummer',
        'Geschäftspartnerbank',
        'Sachverhalt',
        'Zinssperre',
        'Beleglink',
        'Beleginfo - Art 1',
        'Beleginfo - Inhalt 1',
        'Beleginfo - Art 2',
        'Beleginfo - Inhalt 2',
        'Beleginfo - Art 3',
        'Beleginfo - Inhalt 3',
        'Beleginfo - Art 4',
        'Beleginfo - Inhalt 4',
        'Beleginfo - Art 5',
        'Beleginfo - Inhalt 5',
        'Beleginfo - Art 6',
        'Beleginfo - Inhalt 6',
        'Beleginfo - Art 7',
        'Beleginfo - Inhalt 7',
        'Beleginfo - Art 8',
        'Beleginfo - Inhalt 8',
        'KOST1 - Kostenstelle',
        'KOST2 - Kostenstelle',
        'KOST-Menge',
        'EU-Mitgliedstaat u. USt-IdNr.',
        'EU-Steuersatz',
        'Abw. Versteuerungsart',
        'Sachverhalt L+L',
        'Funktionsergänzung L+L',
        'BU 49 Hauptfunktionstyp',
        'BU 49 Hauptfunktionsnummer',
        'BU 49 Funktionsergänzung',
        'Zusatzinformation - Art 1',
        'Zusatzinformation - Inhalt 1',
        'Zusatzinformation - Art 2',
        'Zusatzinformation - Inhalt 2',
        'Zusatzinformation - Art 3',
        'Zusatzinformation - Inhalt 3',
        'Zusatzinformation - Art 4',
        'Zusatzinformation - Inhalt 4',
        'Zusatzinformation - Art 5',
        'Zusatzinformation - Inhalt 5',
        'Zusatzinformation - Art 6',
        'Zusatzinformation - Inhalt 6',
        'Zusatzinformation - Art 7',
        'Zusatzinformation - Inhalt 7',
        'Zusatzinformation - Art 8',
        'Zusatzinformation - Inhalt 8',
        'Zusatzinformation - Art 9',
        'Zusatzinformation - Inhalt 9',
        'Zusatzinformation - Art 10',
        'Zusatzinformation - Inhalt 10',
        'Zusatzinformation - Art 11',
        'Zusatzinformation - Inhalt 11',
        'Zusatzinformation - Art 12',
        'Zusatzinformation - Inhalt 12',
        'Zusatzinformation - Art 13',
        'Zusatzinformation - Inhalt 13',
        'Zusatzinformation - Art 14',
        'Zusatzinformation - Inhalt 14',
        'Zusatzinformation - Art 15',
        'Zusatzinformation - Inhalt 15',
        'Zusatzinformation - Art 16',
        'Zusatzinformation - Inhalt 16',
        'Zusatzinformation - Art 17',
        'Zusatzinformation - Inhalt 17',
        'Zusatzinformation - Art 18',
        'Zusatzinformation - Inhalt 18',
        'Zusatzinformation - Art 19',
        'Zusatzinformation - Inhalt 19',
        'Zusatzinformation - Art 20',
        'Zusatzinformation - Inhalt 20',
        'Stück',
        'Gewicht',
        'Zahlweise',
        'Forderungsart',
        'Veranlagungsjahr',
        'Zugeordnete Fälligkeit',
        'Skontotyp',
        'Auftragsnummer',
        'Buchungstyp',
        'USt-Schlüssel (Anzahlungen)',
        'EU-Mitgliedstaat (Anzahlungen)',
        'Sachverhalt L+L (Anzahlungen)',
        'EU-Steuersatz (Anzahlungen)',
        'Erlöskonto (Anzahlungen)',
        'Herkunft-Kz',
        'Leerfeld',
        'KOST-Datum',
        'SEPA-Mandatsreferenz',
        'Skontosperre',
        'Gesellschaftername',
        'Beteiligtennummer',
        'Identifikationsnummer',
        'Zeichnernummer',
        'Postensperre bis',
        'Bezeichnung SoBil-Sachverhalt',
        'Kennzeichen SoBil-Buchung',
        'Festschreibung',
        'Leistungsdatum',
        'Datum Zuord. Steuerperiode',
        'Fälligkeit',
        'Generalumkehr (GU)',
        'Steuersatz',
        'Land',
        'Abrechnungsreferenz',
        'BVV-Position (Betriebsvermögensvergleich)',
        'EU-Mitgliedstaat u. UStID (Ursprung)',
        'EU-Steuersatz (Ursprung)',
        'Abw. Skontokonto',
    ];

    private const int COLUMN_AMOUNT = 0;
    private const int COLUMN_SIDE = 1;
    private const int COLUMN_CURRENCY = 2;
    private const int COLUMN_ACCOUNT = 6;
    private const int COLUMN_CONTRA = 7;
    private const int COLUMN_DATE = 9;
    private const int COLUMN_VOUCHER = 10;
    private const int COLUMN_TEXT = 13;
    private const int COLUMN_LINK = 19;
    private const int COLUMN_COST_CENTRE = 36;
    private const int COLUMN_FIXED = 113;

    public function __construct(
        private ChartService $chart,
        private VoucherService $vouchers,
        private ClockInterface $clock,
    ) {}

    #[Override]
    public function getKey(): string
    {
        return self::KEY;
    }

    #[Override]
    public function getLabel(): string
    {
        return 'association_admin_exports.exporter_datev';
    }

    #[Override]
    public function refusals(Organization $organization, DateTimeImmutable $from, DateTimeImmutable $through, array $bookings): array
    {
        $refusals = [];
        if ($organization->getDatevConsultant() === null || $organization->getDatevClient() === null) {
            $refusals[] = new TranslatableMessage('association_admin_exports.refusal_datev_settings');
        }
        if (!$this->chart->fiscalYear($organization, $from)->contains($through)) {
            $refusals[] = new TranslatableMessage('association_admin_exports.refusal_datev_one_year');
        }
        $missing = [];
        foreach ($bookings as $booking) {
            if ($booking->getAccount()->getExportAccount() === null) {
                $missing[$booking->getAccount()->getName()] = true;
            }
            $category = $booking->getCategory();
            if ($category !== null && $category->getExportAccount() === null) {
                $missing[$category->getName()] = true;
            }
        }
        if ($missing !== []) {
            $names = array_keys($missing);
            sort($names);
            $refusals[] = new TranslatableMessage('association_admin_exports.refusal_datev_unmapped', ['%names%' => implode(', ', $names)]);
        }

        return $refusals;
    }

    #[Override]
    public function export(Organization $organization, DateTimeImmutable $from, DateTimeImmutable $through, array $bookings, bool $fixed): ExportFile
    {
        $documents = [];
        $rows = [];
        foreach ($bookings as $booking) {
            $partner = $booking->getTransfer();
            if ($partner !== null && $booking->getAmount() < 0) {
                continue;
            }
            $guid = null;
            $files = [];
            foreach ($this->vouchers->of($booking) as $voucher) {
                $contents = $this->vouchers->contents($voucher);
                if ($contents !== null) {
                    $files[sprintf('%s_%d_%s', $booking->getVoucherNumber(), (int) $voucher->getId(), $this->plainName($voucher->getFileName()))] = $contents;
                }
            }
            if ($files !== []) {
                $guid = $this->guid(sprintf('%d:%s', (int) $organization->getId(), $booking->getVoucherNumber()));
                $documents[$guid] = $files;
            }
            $rows[] = $this->row($organization, $booking, $partner, $guid, $fixed);
        }

        $zipPath = (string) tempnam(sys_get_temp_dir(), 'association-datev-');
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The DATEV archive could not be created.');
        }
        $zip->addFromString(self::BATCH_FILE, $this->batch($organization, $from, $through, $rows, $fixed));
        if ($documents !== []) {
            foreach ($documents as $files) {
                foreach ($files as $name => $contents) {
                    $zip->addFromString($name, $contents);
                }
            }
            $zip->addFromString(self::DOCUMENT_FILE, $this->documentXml($documents));
        }
        $zip->close();
        $contents = (string) file_get_contents($zipPath);
        unlink($zipPath);

        return new ExportFile(sprintf('DATEV_%s_%s.zip', $from->format('Ymd'), $through->format('Ymd')), 'application/zip', $contents);
    }

    /**
     * @param list<list<string>> $rows
     */
    public function batch(Organization $organization, DateTimeImmutable $from, DateTimeImmutable $through, array $rows, bool $fixed): string
    {
        $year = $this->chart->fiscalYear($organization, $from);
        $header = [
            $this->text('EXTF'),
            (string) self::VERSION,
            (string) self::CATEGORY,
            $this->text(self::FORMAT),
            (string) self::FORMAT_VERSION,
            $this->clock->now()->format('YmdHis') . '000',
            '',
            $this->text('RE'),
            $this->text(''),
            $this->text(''),
            (string) $organization->getDatevConsultant(),
            (string) $organization->getDatevClient(),
            $year->start->format('Ymd'),
            (string) $organization->getDatevAccountLength(),
            $from->format('Ymd'),
            $through->format('Ymd'),
            $this->text(mb_substr($organization->getName(), 0, 30)),
            $this->text(''),
            '1',
            '0',
            $fixed ? '1' : '0',
            $this->text($organization->getCurrency()),
            '',
            $this->text(''),
            '',
            '',
            $this->text(''),
            '',
            '',
            $this->text(''),
            $this->text(''),
        ];
        $lines = [implode(';', $header), implode(';', array_map($this->text(...), self::COLUMNS))];
        foreach ($rows as $row) {
            $lines[] = implode(';', $row);
        }

        return (string) mb_convert_encoding(implode("\r\n", $lines) . "\r\n", 'Windows-1252', 'UTF-8');
    }

    /**
     * @param array<string, array<string, string>> $documents guid => file name => contents
     */
    public function documentXml(array $documents): string
    {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNs(null, 'archive', self::DOCUMENT_NAMESPACE);
        $xml->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $xml->writeAttribute('version', '6.0');
        $xml->writeAttribute('generatingSystem', 'MeetAgain');
        $xml->startElement('header');
        $xml->writeElement('date', $this->clock->now()->format('Y-m-d\TH:i:s'));
        $xml->endElement();
        $xml->startElement('content');
        foreach ($documents as $guid => $files) {
            $xml->startElement('document');
            $xml->writeAttribute('guid', $guid);
            $xml->writeAttribute('processID', '1');
            foreach (array_keys($files) as $name) {
                $xml->startElement('extension');
                $xml->writeAttribute('xsi:type', 'File');
                $xml->writeAttribute('name', $name);
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    /**
     * @return list<string>
     */
    private function row(Organization $organization, Booking $booking, ?Booking $partner, ?string $guid, bool $fixed): array
    {
        $row = array_fill(0, count(self::COLUMNS), '');
        $amount = $booking->getAmount();
        $account = (string) $booking->getAccount()->getExportAccount();
        $contra = $partner !== null ? (string) $partner->getAccount()->getExportAccount() : (string) $booking->getCategory()?->getExportAccount();
        $row[self::COLUMN_AMOUNT] = number_format(abs($amount) / 100, 2, ',', '');
        $row[self::COLUMN_SIDE] = $this->text($amount >= 0 ? 'S' : 'H');
        $row[self::COLUMN_CURRENCY] = $this->text($booking->getCurrency());
        $row[self::COLUMN_ACCOUNT] = $account;
        $row[self::COLUMN_CONTRA] = $contra;
        $row[self::COLUMN_DATE] = $booking->getBookedOn()->format('dm');
        $row[self::COLUMN_VOUCHER] = $this->text($booking->getVoucherNumber());
        $row[self::COLUMN_TEXT] = $this->text(mb_substr($booking->getText(), 0, self::TEXT_LENGTH));
        $row[self::COLUMN_LINK] = $guid === null ? '' : $this->text(sprintf('BEDI "%s"', $guid));
        $sphere = $booking->getSphere();
        $index = $sphere === null ? false : array_search($sphere, $this->chart->spheres($organization), true);
        $row[self::COLUMN_COST_CENTRE] = $index === false ? '' : $this->text((string) ($index + 1));
        $row[self::COLUMN_FIXED] = $fixed ? '1' : '0';

        return $row;
    }

    private function guid(string $name): string
    {
        $hash = sha1(self::GUID_NAMESPACE . $name);
        $variant = dechex((hexdec($hash[16]) & 0x3) | 0x8);

        return sprintf(
            '%s-%s-5%s-%s%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 13, 3),
            $variant,
            substr($hash, 17, 3),
            substr($hash, 20, 12),
        );
    }

    private function text(string $value): string
    {
        return '"' . str_replace('"', '""', $value) . '"';
    }

    private function plainName(string $name): string
    {
        $plain = (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);

        return mb_substr($plain, -80);
    }
}
