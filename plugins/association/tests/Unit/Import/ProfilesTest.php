<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Import;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Import\Field;
use Plugin\Association\Import\Profile\ClubDesk;
use Plugin\Association\Import\Profile\Dfbnet;
use Plugin\Association\Import\Profile\EasyVerein;
use Plugin\Association\Import\Profile\Generic;
use Plugin\Association\Import\Profile\MeinVerein;
use Plugin\Association\Import\Profiles;
use Plugin\Association\Import\Reader\Csv;
use Plugin\Association\Import\Reader\Xlsx;
use Plugin\Association\Import\RejectedException;
use Plugin\Association\Import\Table;

class ProfilesTest extends TestCase
{
    private const string SAMPLES = __DIR__ . '/../../Fixtures/import/';

    public static function sampleProvider(): iterable
    {
        yield 'DFBnet' => [
            'dfbnet.csv',
            'dfbnet',
            8,
            [
                'Mitglieds-Nr' => Field::MemberNumber,
                'Anrede' => Field::Ignore,
                'Titel' => Field::Ignore,
                'Vorname' => Field::FirstName,
                'Nachname' => Field::LastName,
                'Straße' => Field::Street,
                'PLZ' => Field::PostalCode,
                'Ort' => Field::City,
                'Geburtsdatum' => Field::BirthDate,
                'Telefon' => Field::Phone,
                'Telefon Mobil' => Field::Mobile,
                'E-Mail' => Field::Email,
                'Eintritt Verein' => Field::JoinedOn,
                'Austritt Verein' => Field::ExitOn,
                'Austrittsgrund' => Field::ExitReason,
                'Abteilung_1' => Field::MembershipType,
                'Abteilung_2' => Field::Ignore,
                'IBAN' => Field::Iban,
            ],
        ];
        yield 'ClubDesk' => [
            'clubdesk.csv',
            'clubdesk',
            6,
            [
                'Nachname' => Field::LastName,
                'Vorname' => Field::FirstName,
                'Adresse' => Field::Street,
                'PLZ' => Field::PostalCode,
                'Ort' => Field::City,
                'E-Mail' => Field::Email,
                'Telefon Privat' => Field::Phone,
                'Mobil' => Field::Mobile,
                'Geburtsdatum' => Field::BirthDate,
                'Eintritt' => Field::JoinedOn,
                'Austritt' => Field::ExitOn,
                'Kategorie' => Field::MembershipType,
                'Bemerkungen' => Field::Ignore,
            ],
        ];
        yield 'easyVerein' => [
            'easyverein.xlsx',
            'easyverein',
            8,
            [
                'Mitgliedsnummer' => Field::MemberNumber,
                'Anrede' => Field::Ignore,
                'Titel' => Field::Ignore,
                'Vorname' => Field::FirstName,
                'Nachname' => Field::LastName,
                'Straße' => Field::Street,
                'PLZ' => Field::PostalCode,
                'Ort' => Field::City,
                'Land' => Field::Ignore,
                'Geburtsdatum' => Field::BirthDate,
                'Privat E-Mail' => Field::Email,
                'Telefon privat' => Field::Phone,
                'Mobil privat' => Field::Mobile,
                'Beitrittsdatum' => Field::JoinedOn,
                'Kündigungsdatum' => Field::NoticeReceivedOn,
                'Austrittsdatum' => Field::ExitOn,
                'Austrittsgrund' => Field::ExitReason,
                'Gruppenkürzel (Aktive Posten)' => Field::MembershipType,
                'Mitgliedsnummer des zugehörigen Mitglieds' => Field::Ignore,
            ],
        ];
        yield 'WISO MeinVerein' => [
            'meinverein.xlsx',
            'meinverein',
            7,
            [
                'Mitgliedsnummer' => Field::MemberNumber,
                'Vorname' => Field::FirstName,
                'Nachname' => Field::LastName,
                'Straße & Hausnummer' => Field::Street,
                'PLZ' => Field::PostalCode,
                'Ort' => Field::City,
                'E-Mail (privat)' => Field::Email,
                'Telefon (privat)' => Field::Phone,
                'Mobil (privat)' => Field::Mobile,
                'Geburtsdatum' => Field::BirthDate,
                'Mitglied seit' => Field::JoinedOn,
                'Mitglied bis' => Field::ExitOn,
                'Austrittsgrund' => Field::ExitReason,
                'Abteilung' => Field::MembershipType,
                'Beitrag' => Field::Ignore,
            ],
        ];
        yield 'any other product, English headers' => [
            'generic.csv',
            'generic',
            8,
            [
                'Member number' => Field::MemberNumber,
                'First name' => Field::FirstName,
                'Last name' => Field::LastName,
                'Email' => Field::Email,
                'Phone' => Field::Phone,
                'Street' => Field::Street,
                'House number' => Field::HouseNumber,
                'Postal code' => Field::PostalCode,
                'City' => Field::City,
                'Membership type' => Field::MembershipType,
                'Joined on' => Field::JoinedOn,
                'Notice received on' => Field::NoticeReceivedOn,
                'Exit on' => Field::ExitOn,
                'Exit reason' => Field::ExitReason,
                'Payer number' => Field::PayerNumber,
                'Photo consent' => Field::PhotoConsent,
                'Listing consent' => Field::ListingConsent,
            ],
        ];
    }

    /**
     * @param array<string, Field> $expectedMapping
     */
    #[DataProvider('sampleProvider')]
    public function testEachSampleIsRecognisedAndMapsEveryFieldItCarries(string $file, string $profileKey, int $rowCount, array $expectedMapping): void
    {
        // Arrange
        $profiles = $this->profiles();
        $table = $this->table($file, $profiles);

        // Act
        $profile = $profiles->detect($table);
        $normalised = $profile->normalise($table);
        $mapping = $profiles->suggest($profile, $normalised);

        // Assert
        static::assertSame($profileKey, $profile->getKey());
        static::assertCount($rowCount, $normalised->rows);
        static::assertSame($expectedMapping, array_combine($normalised->header, $mapping));
    }

    public function testDfbnetRowsRepeatedPerDepartmentMergeIntoOneMemberWithTheFirstDepartment(): void
    {
        // Arrange
        $profiles = $this->profiles();
        $table = $this->table('dfbnet.csv', $profiles);

        // Act
        $rows = new Dfbnet()->normalise($table)->rows;

        // Assert
        $jannik = array_values(array_filter($rows, static fn(array $row): bool => $row[0] === '42'));
        static::assertCount(1, $jannik);
        static::assertSame('Jugend', $jannik[0][15]);
    }

    public function testEasyVereinRowsRepeatedPerGroupMergeIntoOneMember(): void
    {
        // Arrange
        $profiles = $this->profiles();
        $table = $this->table('easyverein.xlsx', $profiles);

        // Act
        $rows = new EasyVerein()->normalise($table)->rows;

        // Assert
        $elif = array_values(array_filter($rows, static fn(array $row): bool => $row[0] === '36'));
        static::assertCount(1, $elif);
        static::assertSame('JUG', $elif[0][17]);
    }

    public function testALaterRowOfTheSameMemberFillsOnlyTheCellsLeftEmpty(): void
    {
        // Arrange
        $table = new Table(['Mitglieds-Nr', 'Vorname', 'Nachname', 'E-Mail', 'Ort'], [
            ['7', 'Ada', 'Berg', '',                'Berlin'],
            ['8', 'Jon', 'Tal',  'jon@example.org', 'Bonn'],
            ['7', 'Ada', 'Berg', 'ada@example.org', 'Hamburg'],
        ]);

        // Act
        $merged = new Dfbnet()->normalise($table);

        // Assert
        static::assertSame(
            [
                ['7', 'Ada', 'Berg', 'ada@example.org', 'Berlin'],
                ['8', 'Jon', 'Tal',  'jon@example.org', 'Bonn'],
            ],
            $merged->rows,
        );
    }

    public function testRowsSharingANumberButNotANameStaySeparateForTheCheckToReport(): void
    {
        // Arrange
        $table = new Table(['Mitglieds-Nr', 'Vorname', 'Nachname'], [
            ['7', 'Uwe',   'Rathjen'],
            ['7', 'Karin', 'Wulf'],
        ]);

        // Act
        $rows = new Dfbnet()->normalise($table)->rows;

        // Assert
        static::assertCount(2, $rows);
    }

    public function testClubDesksBookkeepingColumnsVanish(): void
    {
        // Arrange
        $table = $this->table('clubdesk.csv', $this->profiles());

        // Act
        $header = new ClubDesk()->normalise($table)->header;

        // Assert
        static::assertNotContains('[Id]', $header);
        static::assertNotContains('[Zuletzt geändert am]', $header);
        static::assertNotContains('[Zuletzt geändert von]', $header);
    }

    public function testAFieldIsSuggestedForOneColumnOnly(): void
    {
        // Arrange
        $profiles = $this->profiles();
        $table = new Table(['Telefon', 'Telefon privat', 'Name'], []);

        // Act
        $mapping = $profiles->suggest(new Generic(), $table);

        // Assert
        static::assertSame([Field::Phone, Field::Ignore, Field::LastName], $mapping);
    }

    public function testEveryVocabularyKeyIsANormalisedHeader(): void
    {
        // Act & Assert
        foreach ([new ClubDesk(), new EasyVerein(), new Dfbnet(), new MeinVerein(), new Generic()] as $profile) {
            foreach (array_keys($profile->vocabulary()) as $header) {
                static::assertSame(new Table([$header], [])->keys(), [$header], $profile->getKey());
            }
        }
    }

    public function testATitleRowAboveTheHeaderIsSkipped(): void
    {
        // Arrange
        $grid = [
            ['Mitgliederliste Turnverein', ''],
            ['Stand 01.11.2026', ''],
            ['Mitgliedsnummer', ' VORNAME ', 'Nachname'],
            ['1', 'Erika', 'Muster'],
        ];

        // Act
        $table = $this->profiles()->table($grid);

        // Assert
        static::assertSame(['Mitgliedsnummer', ' VORNAME ', 'Nachname'], $table->header);
        static::assertSame([['1', 'Erika', 'Muster']], $table->rows);
    }

    public function testWithoutARecognisedHeaderTheFirstRowIsTheHeader(): void
    {
        // Act
        $table = $this->profiles()->table([
            ['Spalte A', 'Spalte B'],
            ['1',        '2'],
        ]);

        // Assert
        static::assertSame(['Spalte A', 'Spalte B'], $table->header);
    }

    public function testRowsAreFittedToTheTableAndTrailingEmptyColumnsDropped(): void
    {
        // Arrange
        $date = new DateTimeImmutable('2020-01-01');
        $grid = [
            ['Mitgliedsnummer', 'Nachname', '', '', ''],
            ['1', 'Muster', 'Notiz', '', ''],
            ['2', 'Weg', $date],
            ['3'],
        ];

        // Act
        $table = $this->profiles()->table($grid);

        // Assert
        static::assertSame(['Mitgliedsnummer', 'Nachname', ''], $table->header);
        static::assertSame(
            [
                ['1', 'Muster', 'Notiz'],
                ['2', 'Weg',    $date],
                ['3', '',       ''],
            ],
            $table->rows,
        );
    }

    public function testTheExportsFormulaGuardIsTakenOff(): void
    {
        // Act
        $table = $this->profiles()->table([
            ['Mitgliedsnummer', 'Nachname', 'Telefon'],
            ['1',               "'=Muster", "'+49 40 123"],
            ['2',               "'t Hooft", ''],
        ]);

        // Assert
        static::assertSame(
            [
                ['1', '=Muster',  '+49 40 123'],
                ['2', "'t Hooft", ''],
            ],
            $table->rows,
        );
    }

    public function testMoreRowsThanTheCapAreRefusedNotTruncated(): void
    {
        // Arrange
        $grid = [['Mitgliedsnummer', 'Nachname'], ...array_fill(0, Table::MAX_ROWS + 1, ['1', 'Muster'])];

        // Act & Assert
        $this->expectException(RejectedException::class);
        $this->expectExceptionMessage(Table::ERROR_TOO_MANY_ROWS);
        $this->profiles()->table($grid);
    }

    public function testAnEmptyFileIsRefused(): void
    {
        // Act & Assert
        $this->expectException(RejectedException::class);
        $this->profiles()->table([]);
    }

    private function profiles(): Profiles
    {
        return new Profiles([new ClubDesk(), new EasyVerein(), new Dfbnet(), new MeinVerein(), new Generic()]);
    }

    private function table(string $file, Profiles $profiles): Table
    {
        $contents = (string) file_get_contents(self::SAMPLES . $file);
        $reader = new Xlsx()->supports($contents) ? new Xlsx() : new Csv();

        return $profiles->table($reader->read($contents));
    }
}
