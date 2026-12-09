<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Sepa;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\ChargeKind;
use Plugin\Association\Entity\Collection;
use Plugin\Association\Entity\Debit;
use Plugin\Association\Entity\Mandate;
use Plugin\Association\Entity\MandateChannel;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\PaymentMethod;
use Plugin\Association\Sepa\Candidates;
use Plugin\Association\Sepa\Decision;
use Plugin\Association\Sepa\Iban;
use Plugin\Association\Sepa\Matcher;
use Plugin\Association\Sepa\StatementLine;

class MatcherTest extends TestCase
{
    private Organization $organization;
    private Member $dahl;
    private Member $hansen;
    private Charge $dues;
    private Charge $admission;
    private Charge $kids;
    private Debit $debit;

    protected function setUp(): void
    {
        $this->organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        $this->dahl = $this->member(12, 'Marion', 'Dahl');
        $this->hansen = $this->member(40, 'Jörg', 'Hansen');
        $due = new DateTimeImmutable('2026-03-02');
        $this->dues = new Charge($this->dahl, $this->dahl, ChargeKind::Dues, 'JCM-12-2026', 'Beitrag', 18000, $due, PaymentMethod::Transfer, $due);
        $this->admission = new Charge($this->dahl, $this->dahl, ChargeKind::Admission, 'JCM-12-2026A', 'Aufnahme', 2500, $due, PaymentMethod::Transfer, $due);
        $this->kids = new Charge($this->hansen, $this->hansen, ChargeKind::Dues, 'JCM-41-2026', 'Beitrag', 9600, $due, PaymentMethod::Transfer, $due);
        $mandate = new Mandate($this->hansen, 'JCM-40-M1', new DateTimeImmutable('2020-01-01'), MandateChannel::Paper, $due);
        $this->debit = new Debit(new Collection($this->organization, $due, $due), $this->hansen, $mandate, 'JCM-20260302-40', $due);
    }

    public function testTheEndToEndIdFindsTheDebitAndANegativeAmountIsItsReturn(): void
    {
        // Arrange
        $matcher = new Matcher(new Iban());

        // Act
        $settled = $matcher->decide($this->line(9600, endToEndId: 'JCM-20260302-40'), $this->candidates());
        $returned = $matcher->decide($this->line(-9600, endToEndId: 'JCM-20260302-40', returnReason: 'AM04'), $this->candidates());

        // Assert
        static::assertSame([Decision::DEBIT, Decision::RETURN], [$settled->kind, $returned->kind]);
        static::assertSame($this->debit, $returned->debit);
    }

    public function testAReferenceWithTheExactOpenAmountIsAllocated(): void
    {
        // Act
        $decision = new Matcher(new Iban())->decide($this->line(18000, remittance: 'Beitrag jcm-12-2026 danke'), $this->candidates());

        // Assert
        static::assertSame(Decision::REFERENCE, $decision->kind);
        static::assertSame($this->dahl, $decision->payer);
    }

    public function testAReferenceToOneChargeCoveringAllOpenChargesOfThePayerAllocatesThemAll(): void
    {
        // Act
        $decision = new Matcher(new Iban())->decide($this->line(20500, remittance: 'JCM-12-2026'), $this->candidates());

        // Assert
        static::assertSame(Decision::REFERENCE, $decision->kind);
        static::assertCount(2, $decision->allocations);
    }

    public function testWithoutAReferenceTheNameOnlySuggests(): void
    {
        // Act
        $decision = new Matcher(new Iban())->decide($this->line(9600, name: 'HANSEN, JOERG', remittance: 'Kinder'), $this->candidates());

        // Assert
        static::assertSame(Decision::SUGGESTION, $decision->kind);
        static::assertSame($this->hansen, $decision->payer);
    }

    public function testAnAmountThatFitsNothingIsLeftForTheTreasurer(): void
    {
        // Act
        $decision = new Matcher(new Iban())->decide($this->line(5000, name: 'Baeckerei Hansen', remittance: 'Kuchen'), $this->candidates());

        // Assert
        static::assertSame(Decision::NONE, $decision->kind);
    }

    private function candidates(): Candidates
    {
        return new Candidates(
            ['JCM-20260302-40' => $this->debit],
            [['charge' => $this->dues, 'open' => 18000], ['charge' => $this->admission, 'open' => 2500], ['charge' => $this->kids, 'open' => 9600]],
            [],
            [$this->dahl, $this->hansen],
        );
    }

    private function line(
        int $amount,
        ?string $name = null,
        ?string $remittance = null,
        ?string $endToEndId = null,
        ?string $returnReason = null,
    ): StatementLine {
        return new StatementLine(
            null,
            new DateTimeImmutable('2026-03-05'),
            null,
            $amount,
            'EUR',
            $name,
            null,
            $remittance,
            $endToEndId,
            null,
            $returnReason,
            false,
        );
    }

    private function member(int $number, string $first, string $last): Member
    {
        $member = new Member($this->organization, $number, new DateTimeImmutable('2020-01-01'));
        $member->setFirstName($first);
        $member->setLastName($last);

        return $member;
    }
}
