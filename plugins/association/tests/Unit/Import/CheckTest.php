<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Import;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\ExitReason;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Import\Candidate;
use Plugin\Association\Import\Check;
use Plugin\Association\Import\Field;
use Plugin\Association\Import\Parser;
use Plugin\Association\Import\Report;
use Plugin\Association\Import\Table;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Sepa\Iban;
use Plugin\Association\Service\RegisterService;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Translation\TranslatableMessage;

class CheckTest extends TestCase
{
    private const array HEADER = ['Nr', 'Vorname', 'Nachname', 'Eintritt', 'Kündigung', 'Austritt', 'Grund', 'Zahler', 'E-Mail', 'Fotos', 'Geburtsdatum'];
    private const array MAPPING = [
        Field::MemberNumber,
        Field::FirstName,
        Field::LastName,
        Field::JoinedOn,
        Field::NoticeReceivedOn,
        Field::ExitOn,
        Field::ExitReason,
        Field::PayerNumber,
        Field::Email,
        Field::PhotoConsent,
        Field::Ignore,
    ];
    private const int TAKEN_NUMBER = 7;
    private const int HIGHEST_NUMBER = 40;

    public function testAValidRowBecomesAnEntryWithItsSourceFacts(): void
    {
        // Act
        $report = $this->check([['12', 'Marion', 'Dahl', '15.01.1987', '01.09.2019', '31.12.2025', '', '', 'marion@example.org', '15.03.2023', '07.01.1960']]);

        // Assert
        $member = $this->only($report)->member;
        static::assertSame(12, $member->getMemberNumber());
        static::assertSame('Marion Dahl', $member->getDisplayName());
        static::assertSame('1987-01-15', $member->getJoinedOn()->format('Y-m-d'));
        static::assertSame(ExitReason::Notice, $member->getExitReason());
        static::assertSame('2019-09-01', $member->getNoticeReceivedOn()?->format('Y-m-d'));
        static::assertSame('2025-12-31', $member->getExitOn()?->format('Y-m-d'));
        static::assertSame('2023-03-15', $member->getPhotoConsentOn()?->format('Y-m-d'));
        static::assertSame(['Geburtsdatum'], $report->droppedColumns);
    }

    public function testARowWithoutLastNameOrJoinDateIsSkipped(): void
    {
        // Act
        $report = $this->check([
            ['1', 'Erika', '',     '01.01.2020', '', '', '', '', '', '', ''],
            ['2', 'Max',   'Weg',  '',           '', '', '', '', '', '', ''],
            ['3', 'Uwe',   'Timm', '2020-13-01', '', '', '', '', '', '', ''],
        ]);

        // Assert
        static::assertSame(
            [
                ['association_admin_import.finding_no_name'],
                ['association_admin_import.finding_no_join_date'],
                ['association_admin_import.finding_date_unreadable'],
            ],
            $this->errorKeys($report),
        );
    }

    public function testANumberTakenInTheRegisterSkipsTheRow(): void
    {
        // Act
        $report = $this->check([[(string) self::TAKEN_NUMBER, 'Erika', 'Muster', '01.01.2020', '', '', '', '', '', '', '']]);

        // Assert
        static::assertSame([['association_admin_register.violation_number_taken']], $this->errorKeys($report));
    }

    public function testANumberTwiceWithDifferentNamesSkipsBothRowsAndARepeatedRowOnlyTheRepeat(): void
    {
        // Act
        $report = $this->check([
            ['20', 'Uwe',   'Timm',   '01.01.2020', '', '', '', '', '', '', ''],
            ['20', 'Karin', 'Wulf',   '01.01.2020', '', '', '', '', '', '', ''],
            ['21', 'Bernd', 'Ohlsen', '01.01.2020', '', '', '', '', '', '', ''],
            ['21', 'Bernd', 'Ohlsen', '01.01.2020', '', '', '', '', '', '', ''],
        ]);

        // Assert
        static::assertSame(
            [
                ['association_admin_import.finding_number_twice'],
                ['association_admin_import.finding_number_twice'],
                [],
                ['association_admin_import.finding_row_repeated'],
            ],
            $this->errorKeys($report),
        );
    }

    public function testExitBeforeJoinAndNoticeAfterExitSkipTheRow(): void
    {
        // Act
        $report = $this->check([
            ['1', 'Erika', 'Muster', '01.01.2020', '',           '31.12.2019', '', '', '', '', ''],
            ['2', 'Max',   'Weg',    '01.01.2010', '01.02.2020', '31.12.2019', '', '', '', '', ''],
        ]);

        // Assert
        static::assertSame(
            [
                ['association_admin_import.finding_exit_before_join'],
                ['association_admin_import.finding_notice_after_exit'],
            ],
            $this->errorKeys($report),
        );
    }

    public function testRowsWithoutANumberGetTheNextFreeNumbersAfterTheNumberedRows(): void
    {
        // Act
        $report = $this->check([
            ['',   'Erika', 'Muster', '01.01.2020', '', '', '', '', '', '', ''],
            ['55', 'Max',   'Weg',    '01.01.2020', '', '', '', '', '', '', ''],
            ['',   'Uwe',   'Timm',   '01.01.2020', '', '', '', '', '', '', ''],
        ]);

        // Assert
        static::assertSame([56, 55, 57], array_map(static fn(Candidate $candidate): int => $candidate->member->getMemberNumber(), $report->candidates));
        static::assertSame('association_admin_import.finding_number_assigned', $report->candidates[0]->warnings[0]->getMessage());
    }

    public function testAPayerLinkIsKeptWhenValidAndDroppedOtherwise(): void
    {
        // Act
        $report = $this->check([
            ['1', 'Sabine', 'Petersen', '01.01.2020', '', '', '', '',   '', '', ''],
            ['2', 'Jannik', 'Petersen', '01.01.2020', '', '', '', '1',  '', '', ''],
            ['3', 'Lena',   'Kowalski', '01.01.2020', '', '', '', '99', '', '', ''],
            ['4', 'Tim',    'Kowalski', '01.01.2020', '', '', '', '4',  '', '', ''],
            ['5', 'Leon',   'Williams', '01.01.2020', '', '', '', '2',  '', '', ''],
        ]);

        // Assert
        static::assertSame($report->candidates[0]->member, $report->candidates[1]->member->getPayer());
        static::assertSame(['association_admin_import.finding_payer_unknown'], $this->warningKeys($report->candidates[2]));
        static::assertSame(['association_admin_import.finding_payer_dropped'], $this->warningKeys($report->candidates[3]));
        static::assertSame(['association_admin_import.finding_payer_dropped'], $this->warningKeys($report->candidates[4]));
        static::assertCount(5, $report->valid());
    }

    public function testABareYesRecordsTodayWithAWarningAndABadEmailIsDropped(): void
    {
        // Act
        $report = $this->check([['1', 'Erika', 'Muster', '01.01.2020', '', '', '', '', 'not-an-address', 'ja', '']]);

        // Assert
        $candidate = $this->only($report);
        static::assertSame('2026-11-30', $candidate->member->getPhotoConsentOn()?->format('Y-m-d'));
        static::assertNull($candidate->member->getEmail());
        static::assertSame(
            ['association_admin_import.finding_email_dropped', 'association_admin_import.finding_consent_bare_yes'],
            $this->warningKeys($candidate),
        );
    }

    public function testAFormerMemberPastTheRetentionEndIsPseudonymisedAndFormerMembersCanBeLeftOut(): void
    {
        // Arrange
        $rows = [
            ['1', 'Rolf',    'Siemers', '01.05.1971', '20.11.1995', '31.12.1995', '',           '', '', '', ''],
            ['2', 'Hinrich', 'Lüders',  '02.04.1963', '',           '14.02.2024', 'verstorben', '', '', '', ''],
            ['3', 'Erika',   'Muster',  '01.01.2020', '',           '',           '',           '', '', '', ''],
        ];

        // Act
        $included = $this->check($rows);
        $leftOut = $this->check($rows, includeFormer: false);

        // Assert
        static::assertSame([true, false, false], array_map(static fn(Candidate $candidate): bool => $candidate->pseudonymise, $included->candidates));
        static::assertSame(ExitReason::Deceased, $included->candidates[1]->member->getExitReason());
        static::assertSame(1, $included->pseudonymisedCount());
        static::assertCount(1, $leftOut->candidates);
        static::assertSame(2, $leftOut->formerLeftOut);
    }

    public function testBankDataBecomesAMandateOnlyWithAValidIbanAndASigningDay(): void
    {
        // Arrange
        $header = ['Nr', 'Nachname', 'Eintritt', 'Geburtsdatum', 'IBAN', 'BIC', 'Mandatsreferenz', 'Mandatsdatum'];
        $mapping = [
            Field::MemberNumber,
            Field::LastName,
            Field::JoinedOn,
            Field::BirthDate,
            Field::Iban,
            Field::Bic,
            Field::MandateReference,
            Field::MandateSignedOn,
        ];
        $rows = [
            ['1', 'Dahl',   '01.01.2020', '07.01.1960', 'DE89 3704 0044 0532 0130 00', 'cobadeffxxx', 'M-1', '02.01.2020'],
            ['2', 'Weg',    '01.01.2020', 'unbekannt',  'DE00 1234 5678 9012 3456 78', '',            '',    '02.01.2020'],
            ['3', 'Timm',   '01.01.2020', '',           'DE89370400440532013000',      '',            '',    ''],
            ['4', 'Siemer', '01.01.2020', '',           'DE89370400440532013000',      '',            '',    '03.03.2021'],
        ];

        // Act
        $report = $this->check($rows, header: $header, mapping: $mapping);

        // Assert
        [$valid, $invalid, $undated, $unreferenced] = $report->candidates;
        static::assertSame('1960-01-07', $valid->birthDate?->format('Y-m-d'));
        static::assertSame('DE89370400440532013000', $valid->mandate['iban'] ?? null);
        static::assertSame('COBADEFFXXX', $valid->mandate['bic'] ?? null);
        static::assertSame('M-1', $valid->mandate['reference'] ?? null);
        static::assertNull($invalid->mandate);
        static::assertNull($invalid->birthDate);
        static::assertSame(
            ['association_admin_import.finding_birth_date_dropped', 'association_admin_import.finding_mandate_iban_invalid'],
            $this->warningKeys($invalid),
        );
        static::assertNull($undated->mandate);
        static::assertTrue($undated->bankData);
        static::assertSame(['association_admin_import.finding_mandate_no_date'], $this->warningKeys($undated));
        static::assertNull($unreferenced->mandate['reference'] ?? null);
        static::assertSame(['association_admin_import.finding_mandate_reference_generated'], $this->warningKeys($unreferenced));
    }

    /**
     * @param list<list<string>> $rows
     * @param ?list<string> $header
     * @param ?list<Field> $mapping
     */
    private function check(array $rows, bool $includeFormer = true, ?array $header = null, ?array $mapping = null): Report
    {
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $taken = new Member($organization, self::TAKEN_NUMBER, new DateTimeImmutable('2020-01-01'));
        $register = $this->createStub(RegisterService::class);
        $register->method('today')->willReturn(new DateTimeImmutable('2026-11-30'));
        $register->method('matchKey')->willReturnCallback(static fn(string $value): string => mb_strtolower(trim($value)));
        $register
            ->method('exitDateFor')
            ->willReturnCallback(static fn(Member $member, DateTimeImmutable $on): DateTimeImmutable => new DateTimeImmutable($on->format('Y') . '-12-31'));
        $register->method('retentionEndFor')->willReturnCallback(static fn(Member $member): ?DateTimeImmutable => $member->getExitOn() === null
            ? null
            : new DateTimeImmutable(sprintf('%d-12-31', (int) $member->getExitOn()->format('Y') + 10)));
        $register
            ->method('violations')
            ->willReturnCallback(static function (Member $member): array {
                $payer = $member->getPayer();

                return match (true) {
                    $member->getMemberNumber() === self::TAKEN_NUMBER => [new TranslatableMessage('association_admin_register.violation_number_taken')],
                    $payer === $member => [new TranslatableMessage('association_admin_register.violation_payer_self')],
                    $payer?->getPayer() !== null => [new TranslatableMessage('association_admin_register.violation_payer_chain')],
                    default => [],
                };
            });
        $members = $this->createStub(MemberRepository::class);
        $members->method('highestNumber')->willReturn(self::HIGHEST_NUMBER);
        $members->method('findOneByNumber')->willReturnCallback(static fn(Organization $organization, int $number): ?Member => $number === self::TAKEN_NUMBER
            ? $taken
            : null);
        $clock = new MockClock('2026-11-30 10:00');
        $check = new Check($register, $members, new Parser($clock), $clock, new Iban());

        return $check->run($organization, new Table($header ?? self::HEADER, $rows), $mapping ?? self::MAPPING, $includeFormer);
    }

    private function only(Report $report): Candidate
    {
        static::assertCount(1, $report->candidates);

        return $report->candidates[0];
    }

    /**
     * @return list<list<string>>
     */
    private function errorKeys(Report $report): array
    {
        $keys = [];
        foreach ($report->candidates as $candidate) {
            $keys[] = array_map(static fn(TranslatableMessage $message): string => $message->getMessage(), $candidate->errors);
        }

        return $keys;
    }

    /**
     * @return list<string>
     */
    private function warningKeys(Candidate $candidate): array
    {
        return array_map(static fn(TranslatableMessage $message): string => $message->getMessage(), $candidate->warnings);
    }
}
