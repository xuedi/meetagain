<?php declare(strict_types=1);

namespace Plugin\Association\Portability;

use App\Portability\ImportContext;
use App\Portability\Outcome;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\Contact;
use Plugin\Association\Entity\Donation;
use Plugin\Association\Entity\DonationKind;
use Plugin\Association\Entity\DonationOrigin;
use Plugin\Association\Entity\ExemptionKind;
use Plugin\Association\Entity\ExemptionNotice;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Receipt;
use Plugin\Association\Entity\ReceiptKind;
use Plugin\Association\Repository\ContactRepository;
use Plugin\Association\Repository\DonationRepository;
use Plugin\Association\Repository\ExemptionNoticeRepository;
use Plugin\Association\Repository\ReceiptRepository;

readonly class DonationRecords
{
    public const string KIND_NOTICES = 'association_exemption_notices';
    public const string KIND_DONORS = 'association_donors';
    public const string KIND_DONATIONS = 'association_donations';
    public const string KIND_RECEIPTS = 'association_receipts';

    private const string DATE = '!Y-m-d';

    public function __construct(
        private ExemptionNoticeRepository $exemptions,
        private ContactRepository $donors,
        private DonationRepository $donations,
        private ReceiptRepository $receipts,
        private EntityManagerInterface $em,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function export(Organization $organization): array
    {
        return [
            'exemption_notices' => array_map(
                static fn(ExemptionNotice $notice): array => [
                    'kind' => $notice->getKind()->value,
                    'issued_on' => $notice->getIssuedOn()->format('Y-m-d'),
                    'tax_office' => $notice->getTaxOffice(),
                    'tax_number' => $notice->getTaxNumber(),
                    'assessment_period' => $notice->getAssessmentPeriod(),
                    'purposes' => $notice->getPurposes(),
                    'correction_reason' => $notice->getCorrectionReason(),
                    'recorded_by' => $notice->getRecordedBy(),
                    'created_at' => $notice->getCreatedAt()->format(DateTimeInterface::ATOM),
                ],
                $this->exemptions->findBy(['organization' => $organization], ['id' => 'ASC']),
            ),
            'donors' => array_map(
                static fn(Contact $donor): array => [
                    'ref' => $donor->getId(),
                    'name' => $donor->getName(),
                    'street' => $donor->getStreet(),
                    'postal_code' => $donor->getPostalCode(),
                    'city' => $donor->getCity(),
                    'email' => $donor->getEmail(),
                    'created_at' => $donor->getCreatedAt()->format(DateTimeInterface::ATOM),
                ],
                $this->donors->findBy(['organization' => $organization], ['id' => 'ASC']),
            ),
            'receipts' => array_map(
                static fn(Receipt $receipt): array => [
                    'ref' => $receipt->getId(),
                    'year' => $receipt->getYear(),
                    'sequence' => $receipt->getSequence(),
                    'kind' => $receipt->getKind()->value,
                    'member_ref' => $receipt->getMember()?->getId(),
                    'donor_ref' => $receipt->getContact()?->getId(),
                    'total' => $receipt->getTotal(),
                    'issued_on' => $receipt->getIssuedOn()->format('Y-m-d'),
                    'issued_by' => $receipt->getIssuedBy(),
                    'body' => $receipt->getBody(),
                    'checksum' => $receipt->getChecksum(),
                    'template_version' => $receipt->getTemplateVersion(),
                    'rulebook_version' => $receipt->getRulebookVersion(),
                    'exemption' => $receipt->getExemption(),
                    'replaces_ref' => $receipt->getReplaces()?->getId(),
                    'cancelled_on' => $receipt->getCancelledOn()?->format('Y-m-d'),
                    'cancel_reason' => $receipt->getCancelReason(),
                    'created_at' => $receipt->getCreatedAt()->format(DateTimeInterface::ATOM),
                ],
                $this->receipts->findBy(['organization' => $organization], ['id' => 'ASC']),
            ),
            'donations' => array_map(
                static fn(Donation $donation): array => [
                    'member_ref' => $donation->getMember()?->getId(),
                    'donor_ref' => $donation->getContact()?->getId(),
                    'received_on' => $donation->getReceivedOn()->format('Y-m-d'),
                    'kind' => $donation->getKind()->value,
                    'amount' => $donation->getAmount(),
                    'description' => $donation->getDescription(),
                    'origin' => $donation->getOrigin()?->value,
                    'valuation' => $donation->getValuation(),
                    'entry_ref' => $donation->getEntry()?->getId(),
                    'receipt_ref' => $donation->getReceipt()?->getId(),
                    'created_at' => $donation->getCreatedAt()->format(DateTimeInterface::ATOM),
                ],
                $this->donations->findBy(['organization' => $organization], ['id' => 'ASC']),
            ),
        ];
    }

    /**
     * @param array<array-key, mixed> $rows
     */
    public function import(array $rows, Organization $organization, ImportContext $context): void
    {
        foreach ($this->rowsOf($rows, 'exemption_notices') as $row) {
            $this->importNotice($row, $organization, $context);
        }
        foreach ($this->rowsOf($rows, 'donors') as $row) {
            $this->importDonor($row, $organization, $context);
        }
        $created = [];
        foreach ($this->rowsOf($rows, 'receipts') as $row) {
            $receipt = $this->importReceipt($row, $organization, $context);
            if ($receipt !== null) {
                $created[] = [$receipt, $row];
            }
        }
        foreach ($created as [$receipt, $row]) {
            $replaces = $context->resolveRef(Receipt::class, $row['replaces_ref'] ?? null);
            $receipt->setReplaces($replaces instanceof Receipt ? $replaces : null);
        }
        $existing = [];
        foreach ($organization->getId() === null ? [] : $this->donations->findForOrganization($organization) as $donation) {
            $existing[$this->donationKey($donation->getMember(), $donation->getContact(), $donation->getReceivedOn(), $donation->getAmount())] = true;
        }
        foreach ($this->rowsOf($rows, 'donations') as $row) {
            $this->importDonation($row, $organization, $context, $existing);
        }
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importNotice(array $row, Organization $organization, ImportContext $context): void
    {
        $kind = ExemptionKind::tryFrom((string) ($row['kind'] ?? ''));
        $issuedOn = $this->date($row['issued_on'] ?? null);
        $taxNumber = (string) ($row['tax_number'] ?? '');
        if ($kind === null || $issuedOn === null || $taxNumber === '') {
            $context->count(self::KIND_NOTICES, Outcome::Dropped);

            return;
        }
        $existing = $organization->getId() === null
            ? null
            : $this->exemptions->findOneBy(['organization' => $organization, 'kind' => $kind, 'issuedOn' => $issuedOn]);
        if ($existing instanceof ExemptionNotice) {
            $context->count(self::KIND_NOTICES, Outcome::Matched);

            return;
        }

        $notice = new ExemptionNotice($organization, $issuedOn, $this->timestamp($row['created_at'] ?? null));
        $notice->setKind($kind);
        $notice->setTaxOffice((string) ($row['tax_office'] ?? ''));
        $notice->setTaxNumber($taxNumber);
        $notice->setAssessmentPeriod($this->text($row['assessment_period'] ?? null));
        $notice->setPurposes((string) ($row['purposes'] ?? ''));
        $notice->setCorrectionReason($this->text($row['correction_reason'] ?? null));
        $notice->setRecordedBy((string) ($row['recorded_by'] ?? ''));
        $this->em->persist($notice);
        $context->count(self::KIND_NOTICES, Outcome::Created);
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importDonor(array $row, Organization $organization, ImportContext $context): void
    {
        $ref = $row['ref'] ?? null;
        $name = (string) ($row['name'] ?? '');
        if (!is_int($ref) && !is_string($ref) || $name === '') {
            $context->count(self::KIND_DONORS, Outcome::Dropped);

            return;
        }
        $existing = $organization->getId() === null ? null : $this->donors->findOneBy(['organization' => $organization, 'name' => $name]);
        if ($existing instanceof Contact) {
            $context->mapRef(Contact::class, $ref, $existing);
            $context->count(self::KIND_DONORS, Outcome::Matched);

            return;
        }

        $donor = new Contact($organization, $this->timestamp($row['created_at'] ?? null));
        $donor->setName($name);
        $donor->setStreet($this->text($row['street'] ?? null));
        $donor->setPostalCode($this->text($row['postal_code'] ?? null));
        $donor->setCity($this->text($row['city'] ?? null));
        $donor->setEmail($this->text($row['email'] ?? null));
        $this->em->persist($donor);
        $context->mapRef(Contact::class, $ref, $donor);
        $context->count(self::KIND_DONORS, Outcome::Created);
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importReceipt(array $row, Organization $organization, ImportContext $context): ?Receipt
    {
        $ref = $row['ref'] ?? null;
        $year = (int) ($row['year'] ?? 0);
        $sequence = (int) ($row['sequence'] ?? 0);
        $kind = ReceiptKind::tryFrom((string) ($row['kind'] ?? ''));
        $issuedOn = $this->date($row['issued_on'] ?? null);
        $body = (string) ($row['body'] ?? '');
        $member = $context->resolveRef(Member::class, $row['member_ref'] ?? null);
        $donor = $context->resolveRef(Contact::class, $row['donor_ref'] ?? null);
        $hasDonor = $member instanceof Member || $donor instanceof Contact;
        $isIntact = $body !== '' && hash_equals((string) ($row['checksum'] ?? ''), hash('sha256', $body));
        if (!is_int($ref) && !is_string($ref) || $year < 1 || $sequence < 1 || $kind === null || $issuedOn === null || !$hasDonor || !$isIntact) {
            $context->count(self::KIND_RECEIPTS, Outcome::Dropped);

            return null;
        }
        $existing = $organization->getId() === null ? null : $this->receipts->findOneByNumber($organization, $year, $sequence);
        if ($existing instanceof Receipt) {
            $context->mapRef(Receipt::class, $ref, $existing);
            $context->count(self::KIND_RECEIPTS, Outcome::Matched);

            return null;
        }

        $receipt = new Receipt(
            $organization,
            $year,
            $sequence,
            $kind,
            $member instanceof Member ? $member : null,
            $donor instanceof Contact ? $donor : null,
            (int) ($row['total'] ?? 0),
            $issuedOn,
            (string) ($row['issued_by'] ?? ''),
            $body,
            (string) ($row['template_version'] ?? ''),
            (string) ($row['rulebook_version'] ?? ''),
            is_array($row['exemption'] ?? null) ? $row['exemption'] : [],
            $this->timestamp($row['created_at'] ?? null),
        );
        $cancelledOn = $this->date($row['cancelled_on'] ?? null);
        if ($cancelledOn !== null) {
            $receipt->cancel($cancelledOn, (string) ($row['cancel_reason'] ?? ''));
        }
        $this->em->persist($receipt);
        $context->mapRef(Receipt::class, $ref, $receipt);
        $context->count(self::KIND_RECEIPTS, Outcome::Created);

        return $receipt;
    }

    /**
     * @param array<array-key, mixed> $row
     * @param array<string, true> $existing
     */
    private function importDonation(array $row, Organization $organization, ImportContext $context, array &$existing): void
    {
        $member = $context->resolveRef(Member::class, $row['member_ref'] ?? null);
        $member = $member instanceof Member ? $member : null;
        $donor = $context->resolveRef(Contact::class, $row['donor_ref'] ?? null);
        $donor = $donor instanceof Contact ? $donor : null;
        $receivedOn = $this->date($row['received_on'] ?? null);
        $kind = DonationKind::tryFrom((string) ($row['kind'] ?? ''));
        $amount = (int) ($row['amount'] ?? 0);
        if ($member === null && $donor === null || $receivedOn === null || $kind === null || $amount < 1) {
            $context->count(self::KIND_DONATIONS, Outcome::Dropped);

            return;
        }
        $key = $this->donationKey($member, $donor, $receivedOn, $amount);
        if (isset($existing[$key])) {
            $context->count(self::KIND_DONATIONS, Outcome::Matched);

            return;
        }

        $donation = new Donation($organization, $member, $donor, $receivedOn, $kind, $amount, $this->timestamp($row['created_at'] ?? null));
        $donation->setDescription($this->text($row['description'] ?? null));
        $donation->setOrigin(DonationOrigin::tryFrom((string) ($row['origin'] ?? '')));
        $donation->setValuation($this->text($row['valuation'] ?? null));
        $entry = $context->resolveRef(BankEntry::class, $row['entry_ref'] ?? null);
        $donation->setEntry($entry instanceof BankEntry ? $entry : null);
        $receipt = $context->resolveRef(Receipt::class, $row['receipt_ref'] ?? null);
        $donation->setReceipt($receipt instanceof Receipt ? $receipt : null);
        $this->em->persist($donation);
        $existing[$key] = true;
        $context->count(self::KIND_DONATIONS, Outcome::Created);
    }

    private function donationKey(?Member $member, ?Contact $donor, DateTimeImmutable $receivedOn, int $amount): string
    {
        $who = '-';
        if ($member !== null) {
            $who = 'm' . spl_object_id($member);
        } elseif ($donor !== null) {
            $who = 'd' . spl_object_id($donor);
        }

        return sprintf('%s|%s|%d', $who, $receivedOn->format('Y-m-d'), $amount);
    }

    /**
     * @param array<array-key, mixed> $rows
     * @return list<array<array-key, mixed>>
     */
    private function rowsOf(array $rows, string $key): array
    {
        $group = $rows[$key] ?? [];
        if (!is_array($group)) {
            return [];
        }

        return array_values(array_filter($group, is_array(...)));
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat(self::DATE, $value) : false;

        return $date === false ? null : $date;
    }

    private function timestamp(mixed $value): DateTimeImmutable
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value) : false;

        return $date === false ? new DateTimeImmutable() : $date;
    }
}
