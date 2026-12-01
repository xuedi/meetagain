<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Service;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\ExitReason;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\RegisterExport;
use Plugin\Association\Repository\RegisterExportRepository;
use Plugin\Association\Service\ExportService;
use Plugin\Association\Service\RegisterService;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Translation\IdentityTranslator;

class ExportServiceTest extends TestCase
{
    public function testTheCsvOpensInASpreadsheetAndCarriesOnlyTheChosenFieldsOfCurrentMembers(): void
    {
        // Arrange
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $current = $this->member($organization, 1, 'Erika', 'Müster; Jr.');
        $current->setStreet('Musterweg 1');
        $current->setPostalCode('22083');
        $current->setCity('Hamburg');
        $current->setEmail('erika@example.org');
        $current->setPhone('040 123');
        $former = $this->member($organization, 2, 'Max', 'Weg');
        $former->recordExit(new DateTimeImmutable('2025-06-30'), ExitReason::Other);
        $register = $this->createStub(RegisterService::class);
        $register->method('today')->willReturn(new DateTimeImmutable('2026-11-30'));
        $service = new ExportService(
            $this->createStub(RegisterExportRepository::class),
            $register,
            new IdentityTranslator(),
            $this->createStub(EntityManagerInterface::class),
            new MockClock('2026-11-30'),
        );

        // Act
        $csv = $service->csv([$current, $former], [RegisterExport::FIELD_NAME, RegisterExport::FIELD_ADDRESS]);

        // Assert
        static::assertStringStartsWith(ExportService::BOM, $csv);
        static::assertSame(
            [
                'association_admin_register.csv_number;association_admin_register.csv_first_name;association_admin_register.csv_last_name;'
                    . 'association_admin_register.csv_street;association_admin_register.csv_postal_code;association_admin_register.csv_city',
                '1;Erika;"Müster; Jr.";"Musterweg 1";22083;Hamburg',
            ],
            explode("\n", trim(substr($csv, strlen(ExportService::BOM)))),
        );
    }

    public function testACellThatASpreadsheetWouldRunAsAFormulaIsPrefixedWithAnApostrophe(): void
    {
        // Arrange
        $organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $member = $this->member($organization, 1, '=HYPERLINK("http://x")', '@SUM(A1)');
        $member->setEmail("\tmail@example.org");
        $member->setPhone('+49 40 123');
        $register = $this->createStub(RegisterService::class);
        $register->method('today')->willReturn(new DateTimeImmutable('2026-11-30'));
        $service = new ExportService(
            $this->createStub(RegisterExportRepository::class),
            $register,
            new IdentityTranslator(),
            $this->createStub(EntityManagerInterface::class),
            new MockClock('2026-11-30'),
        );

        // Act
        $csv = $service->csv([$member], [RegisterExport::FIELD_NAME, RegisterExport::FIELD_EMAIL, RegisterExport::FIELD_PHONE]);

        // Assert
        $lines = explode("\n", trim(substr($csv, strlen(ExportService::BOM))));
        static::assertSame("1;\"'=HYPERLINK(\"\"http://x\"\")\";'@SUM(A1);\"'\tmail@example.org\";\"'+49 40 123\"", $lines[1]);
    }

    private function member(Organization $organization, int $number, string $firstName, string $lastName): Member
    {
        $member = new Member($organization, $number, new DateTimeImmutable('2020-01-01'));
        $member->setFirstName($firstName);
        $member->setLastName($lastName);

        return $member;
    }
}
