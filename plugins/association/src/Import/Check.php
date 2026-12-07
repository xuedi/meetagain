<?php declare(strict_types=1);

namespace Plugin\Association\Import;

use DateTimeImmutable;
use Plugin\Association\Entity\ExitReason;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Sepa\Iban;
use Plugin\Association\Service\RegisterService;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;

readonly class Check
{
    public const int MAX_NUMBER = 2_147_483_647;
    private const string KEY = 'association_admin_import.';
    private const string VIOLATION_NUMBER_TAKEN = 'association_admin_register.violation_number_taken';

    public function __construct(
        private RegisterService $register,
        private MemberRepository $members,
        private Parser $parser,
        private ClockInterface $clock,
        private Iban $iban,
    ) {}

    /**
     * @param list<Field> $mapping
     */
    public function run(Organization $organization, Table $table, array $mapping, bool $includeFormer): Report
    {
        $columns = [];
        foreach ($mapping as $index => $field) {
            if ($field !== Field::Ignore) {
                $columns[$field->value] = $index;
            }
        }

        $today = $this->register->today();
        $candidates = [];
        $formerLeftOut = 0;
        foreach ($table->rows as $index => $row) {
            $candidate = $this->candidate($organization, $index + 1, $row, $columns);
            if (!$includeFormer && $candidate->member->isFormer($today)) {
                ++$formerLeftOut;
                continue;
            }
            $candidates[] = $candidate;
        }

        $this->checkNumbers($candidates);
        $this->assignNumbers($organization, $candidates);
        $this->linkPayers($organization, $candidates);
        foreach ($candidates as $candidate) {
            if ($candidate->mandate !== null && $candidate->member->getPayer() !== null) {
                $candidate->addWarning(self::KEY . 'finding_mandate_to_payer', ['%number%' => $candidate->member->getPayer()->getMemberNumber()]);
            }
            $retentionEnd = $candidate->member->isFormer($today) ? $this->register->retentionEndFor($candidate->member) : null;
            if ($candidate->isValid() && $retentionEnd !== null && $retentionEnd < $today) {
                $candidate->markForPseudonymisation();
            }
        }

        return new Report($candidates, $this->dropped($table, $mapping), $formerLeftOut);
    }

    /**
     * @param list<string|DateTimeImmutable> $row
     * @param array<string, int> $columns
     */
    private function candidate(Organization $organization, int $position, array $row, array $columns): Candidate
    {
        $number = $this->text($row, $columns, Field::MemberNumber);
        $hasNumber = ctype_digit($number) && (int) $number > 0 && (int) $number <= self::MAX_NUMBER;
        $member = new Member($organization, $hasNumber ? (int) $number : 0, $this->clock->now());
        $payer = $this->text($row, $columns, Field::PayerNumber);
        $candidate = new Candidate(
            $position,
            $member,
            $number !== '',
            $this->text($row, $columns, Field::MembershipType),
            ctype_digit($payer) && (int) $payer <= self::MAX_NUMBER ? (int) $payer : null,
        );

        if ($number !== '' && !$hasNumber) {
            $candidate->addError(self::KEY . 'finding_number_invalid', ['%value%' => $number]);
        }
        if ($payer !== '' && $candidate->payerNumber === null) {
            $candidate->addWarning(self::KEY . 'finding_payer_unknown', ['%number%' => $payer]);
        }
        $this->readName($candidate, $row, $columns);
        $this->readContact($candidate, $row, $columns);
        $this->readDates($candidate, $row, $columns);
        $this->readConsents($candidate, $row, $columns);
        $this->readFinance($candidate, $row, $columns);

        return $candidate;
    }

    /**
     * @param list<string|DateTimeImmutable> $row
     * @param array<string, int> $columns
     */
    private function readName(Candidate $candidate, array $row, array $columns): void
    {
        $first = $this->text($row, $columns, Field::FirstName);
        $last = $this->text($row, $columns, Field::LastName);
        $full = $this->text($row, $columns, Field::FullName);
        if ($last === '' && $full !== '') {
            [$splitFirst, $last] = $this->parser->fullName($full);
            $first = $first === '' ? $splitFirst : $first;
        }
        $candidate->member->setFirstName($first);
        $candidate->member->setLastName($last);
        if ($last === '') {
            $candidate->addError(self::KEY . 'finding_no_name');
        }
    }

    /**
     * @param list<string|DateTimeImmutable> $row
     * @param array<string, int> $columns
     */
    private function readContact(Candidate $candidate, array $row, array $columns): void
    {
        $member = $candidate->member;
        $email = $this->text($row, $columns, Field::Email);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $candidate->addWarning(self::KEY . 'finding_email_dropped', ['%value%' => $email]);
            $email = '';
        }
        $phone = $this->text($row, $columns, Field::Phone);
        if ($phone === '') {
            $phone = $this->text($row, $columns, Field::Mobile);
        }
        $street = $this->parser->street($this->text($row, $columns, Field::Street), $this->text($row, $columns, Field::HouseNumber));

        $member->setEmail($this->nullable($email));
        $member->setPhone($this->nullable($phone));
        $member->setStreet($this->nullable($street));
        $member->setPostalCode($this->nullable($this->text($row, $columns, Field::PostalCode)));
        $member->setCity($this->nullable($this->text($row, $columns, Field::City)));
    }

    /**
     * @param list<string|DateTimeImmutable> $row
     * @param array<string, int> $columns
     */
    private function readDates(Candidate $candidate, array $row, array $columns): void
    {
        $member = $candidate->member;
        $joinedOn = $this->date($candidate, $row, $columns, Field::JoinedOn);
        if ($joinedOn === null) {
            if ($this->text($row, $columns, Field::JoinedOn) === '') {
                $candidate->addError(self::KEY . 'finding_no_join_date');
            }

            return;
        }
        $member->setJoinedOn($joinedOn);

        $noticeOn = $this->date($candidate, $row, $columns, Field::NoticeReceivedOn);
        $exitOn = $this->date($candidate, $row, $columns, Field::ExitOn);
        $reason = $this->parser->exitReason($this->cell($row, $columns, Field::ExitReason));
        if ($exitOn !== null && $exitOn < $joinedOn) {
            $candidate->addError(self::KEY . 'finding_exit_before_join');

            return;
        }
        if ($noticeOn !== null && $exitOn !== null && $noticeOn > $exitOn) {
            $candidate->addError(self::KEY . 'finding_notice_after_exit');

            return;
        }

        if ($exitOn === null) {
            if ($noticeOn !== null) {
                $member->recordNotice($noticeOn, $this->register->exitDateFor($member, $noticeOn));
                $candidate->addWarning(self::KEY . 'finding_exit_computed');
            }

            return;
        }
        if ($reason !== null && $reason !== ExitReason::Notice) {
            $member->recordExit($exitOn, $reason);
        } elseif ($noticeOn !== null || $reason === ExitReason::Notice) {
            $member->recordNotice($noticeOn ?? $exitOn, $exitOn);
        } else {
            $member->recordExit($exitOn, ExitReason::Other);
        }
    }

    /**
     * @param list<string|DateTimeImmutable> $row
     * @param array<string, int> $columns
     */
    private function readConsents(Candidate $candidate, array $row, array $columns): void
    {
        $member = $candidate->member;
        $today = $this->register->today();
        $consents = [
            Field::ListingConsent->value => $member->setListingConsentOn(...),
            Field::PhotoConsent->value => $member->setPhotoConsentOn(...),
            Field::PublicationConsent->value => $member->setPublicationConsentOn(...),
        ];
        foreach ($consents as $field => $set) {
            $consent = $this->parser->consent($this->cell($row, $columns, Field::from($field)));
            if ($consent === true) {
                $candidate->addWarning(self::KEY . 'finding_consent_bare_yes', ['%field%' => new TranslatableMessage(Field::from($field)->label())]);
                $consent = $today;
            }
            $set($consent);
        }

        $notice = $this->cell($row, $columns, Field::PrivacyNoticeGivenOn);
        $noticeOn = $this->parser->date($notice);
        if ($noticeOn === null && $this->parser->text($notice) !== '') {
            $candidate->addWarning(self::KEY . 'finding_privacy_notice_dropped', ['%value%' => $this->parser->text($notice)]);
        }
        $member->setPrivacyNoticeGivenOn($noticeOn);
    }

    /**
     * @param list<string|DateTimeImmutable> $row
     * @param array<string, int> $columns
     */
    private function readFinance(Candidate $candidate, array $row, array $columns): void
    {
        $birth = $this->cell($row, $columns, Field::BirthDate);
        $birthDate = $this->parser->date($birth);
        if ($birthDate === null && $this->parser->text($birth) !== '') {
            $candidate->addWarning(self::KEY . 'finding_birth_date_dropped', ['%value%' => $this->parser->text($birth)]);
        }
        $candidate->setBirthDate($birthDate);

        $iban = $this->iban->normalise($this->text($row, $columns, Field::Iban));
        if ($iban === '') {
            return;
        }
        $candidate->noteBankData();
        if (!$this->iban->isValid($iban)) {
            $candidate->addWarning(self::KEY . 'finding_mandate_iban_invalid');

            return;
        }
        $signedOn = $this->parser->date($this->cell($row, $columns, Field::MandateSignedOn));
        if ($signedOn === null) {
            $candidate->addWarning(self::KEY . 'finding_mandate_no_date');

            return;
        }
        $reference = $this->text($row, $columns, Field::MandateReference);
        if ($reference === '') {
            $candidate->addWarning(self::KEY . 'finding_mandate_reference_generated');
        }
        $bic = strtoupper($this->text($row, $columns, Field::Bic));
        $candidate->setMandate([
            'iban' => $iban,
            'bic' => $bic === '' ? null : $bic,
            'holder' => $this->nullable($this->text($row, $columns, Field::AccountHolder)),
            'reference' => $this->nullable($reference),
            'signedOn' => $signedOn,
        ]);
    }

    /**
     * @param list<Candidate> $candidates
     */
    private function checkNumbers(array $candidates): void
    {
        $byNumber = [];
        foreach ($candidates as $candidate) {
            $number = $candidate->member->getMemberNumber();
            if ($number > 0) {
                $byNumber[$number][] = $candidate;
            }
        }

        foreach ($byNumber as $number => $holders) {
            if (count($holders) > 1) {
                $sameName = $this->sameName($holders);
                foreach ($holders as $position => $holder) {
                    if (!$sameName) {
                        $holder->addError(self::KEY . 'finding_number_twice', ['%number%' => $number]);
                    } elseif ($position > 0) {
                        $holder->addError(self::KEY . 'finding_row_repeated', ['%row%' => $holders[0]->row]);
                    }
                }
            }
            foreach ($this->register->violations($holders[0]->member) as $violation) {
                if ($violation->getMessage() === self::VIOLATION_NUMBER_TAKEN) {
                    $holders[0]->addViolation($violation);
                }
            }
        }
    }

    /**
     * @param list<Candidate> $candidates
     */
    private function assignNumbers(Organization $organization, array $candidates): void
    {
        $next = $this->members->highestNumber($organization);
        foreach ($candidates as $candidate) {
            $next = max($next, $candidate->member->getMemberNumber());
        }
        foreach ($candidates as $candidate) {
            if (!$candidate->numbered && $candidate->isValid()) {
                $candidate->member->setMemberNumber(++$next);
                $candidate->addWarning(self::KEY . 'finding_number_assigned', ['%number%' => $next]);
            }
        }
    }

    /**
     * @param list<Candidate> $candidates
     */
    private function linkPayers(Organization $organization, array $candidates): void
    {
        $inFile = [];
        foreach ($candidates as $candidate) {
            if ($candidate->isValid()) {
                $inFile[$candidate->member->getMemberNumber()] = $candidate->member;
            }
        }

        $payers = [];
        foreach ($candidates as $candidate) {
            $number = $candidate->payerNumber;
            if ($number === null || !$candidate->isValid()) {
                continue;
            }
            $payer = $inFile[$number] ?? $this->members->findOneByNumber($organization, $number);
            if ($payer === null || $payer->isPseudonymised()) {
                $candidate->addWarning(self::KEY . 'finding_payer_unknown', ['%number%' => $number]);
                continue;
            }

            $candidate->member->setPayer($payer);
            if (isset($payers[spl_object_id($candidate->member)]) || $this->register->violations($candidate->member) !== []) {
                $candidate->member->setPayer(null);
                $candidate->addWarning(self::KEY . 'finding_payer_dropped', ['%number%' => $number]);
                continue;
            }
            $payers[spl_object_id($payer)] = true;
        }
    }

    /**
     * @param list<Candidate> $holders
     */
    private function sameName(array $holders): bool
    {
        $names = [];
        foreach ($holders as $holder) {
            $names[$this->register->matchKey($holder->member->getDisplayName())] = true;
        }

        return count($names) === 1;
    }

    /**
     * @param list<Field> $mapping
     * @return list<string>
     */
    private function dropped(Table $table, array $mapping): array
    {
        $dropped = [];
        foreach ($table->header as $index => $header) {
            if (($mapping[$index] ?? Field::Ignore) === Field::Ignore && trim($header) !== '') {
                $dropped[] = $header;
            }
        }

        return $dropped;
    }

    /**
     * @param list<string|DateTimeImmutable> $row
     * @param array<string, int> $columns
     */
    private function date(Candidate $candidate, array $row, array $columns, Field $field): ?DateTimeImmutable
    {
        $cell = $this->cell($row, $columns, $field);
        $date = $this->parser->date($cell);
        if ($date === null && $this->parser->text($cell) !== '') {
            $candidate->addError(self::KEY . 'finding_date_unreadable', [
                '%field%' => new TranslatableMessage($field->label()),
                '%value%' => $this->parser->text($cell),
            ]);
        }

        return $date;
    }

    /**
     * @param list<string|DateTimeImmutable> $row
     * @param array<string, int> $columns
     */
    private function cell(array $row, array $columns, Field $field): string|DateTimeImmutable
    {
        return isset($columns[$field->value]) ? $row[$columns[$field->value]] ?? '' : '';
    }

    /**
     * @param list<string|DateTimeImmutable> $row
     * @param array<string, int> $columns
     */
    private function text(array $row, array $columns, Field $field): string
    {
        return trim($this->parser->text($this->cell($row, $columns, $field)));
    }

    private function nullable(string $value): ?string
    {
        return $value === '' ? null : $value;
    }
}
