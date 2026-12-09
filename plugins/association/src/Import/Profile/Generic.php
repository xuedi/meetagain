<?php declare(strict_types=1);

namespace Plugin\Association\Import\Profile;

use DateTimeImmutable;
use Plugin\Association\Import\Field;
use Plugin\Association\Import\ProfileInterface;
use Plugin\Association\Import\Table;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: -100)]
readonly class Generic implements ProfileInterface
{
    private const array VOCABULARY = [
        'mitgliedsnummer' => Field::MemberNumber,
        'mitglieds-nr' => Field::MemberNumber,
        'mitglieds-nr.' => Field::MemberNumber,
        'mitgliedsnr' => Field::MemberNumber,
        'mitgliedsnr.' => Field::MemberNumber,
        'mitglieder-nr.' => Field::MemberNumber,
        'mitgliedernummer' => Field::MemberNumber,
        'nr' => Field::MemberNumber,
        'nr.' => Field::MemberNumber,
        'nummer' => Field::MemberNumber,
        'member number' => Field::MemberNumber,
        'membership number' => Field::MemberNumber,
        'member no' => Field::MemberNumber,
        'member no.' => Field::MemberNumber,
        'member id' => Field::MemberNumber,
        'number' => Field::MemberNumber,
        'no.' => Field::MemberNumber,
        'vorname' => Field::FirstName,
        'first name' => Field::FirstName,
        'firstname' => Field::FirstName,
        'given name' => Field::FirstName,
        'nachname' => Field::LastName,
        'name' => Field::LastName,
        'familienname' => Field::LastName,
        'last name' => Field::LastName,
        'lastname' => Field::LastName,
        'surname' => Field::LastName,
        'family name' => Field::LastName,
        'vollständiger name' => Field::FullName,
        'name, vorname' => Field::FullName,
        'anzeigename' => Field::FullName,
        'full name' => Field::FullName,
        'e-mail' => Field::Email,
        'email' => Field::Email,
        'e-mail-adresse' => Field::Email,
        'e-mail adresse' => Field::Email,
        'email-adresse' => Field::Email,
        'email address' => Field::Email,
        'e-mail address' => Field::Email,
        'telefon' => Field::Phone,
        'telefonnummer' => Field::Phone,
        'telefon privat' => Field::Phone,
        'tel.' => Field::Phone,
        'festnetz' => Field::Phone,
        'phone' => Field::Phone,
        'telephone' => Field::Phone,
        'phone number' => Field::Phone,
        'mobil' => Field::Mobile,
        'mobiltelefon' => Field::Mobile,
        'mobilnummer' => Field::Mobile,
        'handy' => Field::Mobile,
        'handynummer' => Field::Mobile,
        'mobile' => Field::Mobile,
        'mobile phone' => Field::Mobile,
        'cell phone' => Field::Mobile,
        'straße' => Field::Street,
        'strasse' => Field::Street,
        'straße und hausnummer' => Field::Street,
        'adresse' => Field::Street,
        'anschrift' => Field::Street,
        'street' => Field::Street,
        'address' => Field::Street,
        'street address' => Field::Street,
        'hausnummer' => Field::HouseNumber,
        'hausnr.' => Field::HouseNumber,
        'hausnr' => Field::HouseNumber,
        'house number' => Field::HouseNumber,
        'plz' => Field::PostalCode,
        'postleitzahl' => Field::PostalCode,
        'postal code' => Field::PostalCode,
        'postcode' => Field::PostalCode,
        'zip' => Field::PostalCode,
        'zip code' => Field::PostalCode,
        'ort' => Field::City,
        'wohnort' => Field::City,
        'stadt' => Field::City,
        'city' => Field::City,
        'town' => Field::City,
        'mitgliedsart' => Field::MembershipType,
        'mitgliedschaft' => Field::MembershipType,
        'beitragsart' => Field::MembershipType,
        'beitragsgruppe' => Field::MembershipType,
        'abteilung' => Field::MembershipType,
        'membership type' => Field::MembershipType,
        'membership' => Field::MembershipType,
        'type' => Field::MembershipType,
        'category' => Field::MembershipType,
        'eintritt' => Field::JoinedOn,
        'eintrittsdatum' => Field::JoinedOn,
        'eintritt am' => Field::JoinedOn,
        'beitritt' => Field::JoinedOn,
        'beitrittsdatum' => Field::JoinedOn,
        'mitglied seit' => Field::JoinedOn,
        'joined' => Field::JoinedOn,
        'joined on' => Field::JoinedOn,
        'join date' => Field::JoinedOn,
        'member since' => Field::JoinedOn,
        'kündigung' => Field::NoticeReceivedOn,
        'kündigungsdatum' => Field::NoticeReceivedOn,
        'kündigung am' => Field::NoticeReceivedOn,
        'kündigung eingegangen' => Field::NoticeReceivedOn,
        'notice' => Field::NoticeReceivedOn,
        'notice received' => Field::NoticeReceivedOn,
        'notice received on' => Field::NoticeReceivedOn,
        'austritt' => Field::ExitOn,
        'austrittsdatum' => Field::ExitOn,
        'austritt am' => Field::ExitOn,
        'ausgetreten am' => Field::ExitOn,
        'mitglied bis' => Field::ExitOn,
        'exit' => Field::ExitOn,
        'exit date' => Field::ExitOn,
        'exit on' => Field::ExitOn,
        'left on' => Field::ExitOn,
        'member until' => Field::ExitOn,
        'austrittsgrund' => Field::ExitReason,
        'kündigungsgrund' => Field::ExitReason,
        'exit reason' => Field::ExitReason,
        'reason for leaving' => Field::ExitReason,
        'zahler' => Field::PayerNumber,
        'beitragszahler' => Field::PayerNumber,
        'zahlernummer' => Field::PayerNumber,
        'zahler-nr.' => Field::PayerNumber,
        'payer' => Field::PayerNumber,
        'payer number' => Field::PayerNumber,
        'paid by' => Field::PayerNumber,
        'einwilligung mitgliederliste' => Field::ListingConsent,
        'einwilligung adressliste' => Field::ListingConsent,
        'listing consent' => Field::ListingConsent,
        'einwilligung fotos' => Field::PhotoConsent,
        'fotoeinwilligung' => Field::PhotoConsent,
        'foto-einwilligung' => Field::PhotoConsent,
        'bildrechte' => Field::PhotoConsent,
        'photo consent' => Field::PhotoConsent,
        'einwilligung veröffentlichung' => Field::PublicationConsent,
        'publication consent' => Field::PublicationConsent,
        'datenschutzhinweis' => Field::PrivacyNoticeGivenOn,
        'datenschutzhinweis erhalten' => Field::PrivacyNoticeGivenOn,
        'datenschutzinformation erhalten' => Field::PrivacyNoticeGivenOn,
        'privacy notice' => Field::PrivacyNoticeGivenOn,
        'privacy notice given' => Field::PrivacyNoticeGivenOn,
    ];

    protected const array FINANCE_VOCABULARY = [
        'geburtsdatum' => Field::BirthDate,
        'geburtstag' => Field::BirthDate,
        'geb.-datum' => Field::BirthDate,
        'date of birth' => Field::BirthDate,
        'birth date' => Field::BirthDate,
        'iban' => Field::Iban,
        'bankverbindung iban' => Field::Iban,
        'bic' => Field::Bic,
        'bic/swift' => Field::Bic,
        'kontoinhaber' => Field::AccountHolder,
        'kontoinhaber/in' => Field::AccountHolder,
        'account holder' => Field::AccountHolder,
        'mandatsreferenz' => Field::MandateReference,
        'sepa-mandatsreferenz' => Field::MandateReference,
        'mandate reference' => Field::MandateReference,
        'mandatsdatum' => Field::MandateSignedOn,
        'datum des mandats' => Field::MandateSignedOn,
        'mandat erteilt am' => Field::MandateSignedOn,
        'sepa-mandat vom' => Field::MandateSignedOn,
        'mandate date' => Field::MandateSignedOn,
    ];

    public function getKey(): string
    {
        return 'generic';
    }

    public function getLabel(): string
    {
        return 'association_admin_import.profile_' . $this->getKey();
    }

    public function matches(Table $table): bool
    {
        return true;
    }

    public function vocabulary(): array
    {
        return self::VOCABULARY;
    }

    public function normalise(Table $table): Table
    {
        return $table;
    }

    /**
     * @param list<string> $headers
     */
    protected function hasHeader(Table $table, array $headers): bool
    {
        foreach ($table->keys() as $key) {
            if (in_array($key, $headers, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $headers
     */
    protected function withoutColumns(Table $table, array $headers): Table
    {
        $kept = [];
        foreach ($table->keys() as $index => $key) {
            if (!in_array($key, $headers, true)) {
                $kept[] = $index;
            }
        }

        $header = [];
        foreach ($kept as $index) {
            $header[] = $table->header[$index];
        }
        $rows = [];
        foreach ($table->rows as $row) {
            $cells = [];
            foreach ($kept as $index) {
                $cells[] = $row[$index];
            }
            $rows[] = $cells;
        }

        return new Table($header, $rows);
    }

    protected function mergeRepeatedMembers(Table $table): Table
    {
        $numberColumn = null;
        $nameColumns = [];
        $vocabulary = $this->vocabulary();
        foreach ($table->keys() as $index => $key) {
            $field = $vocabulary[$key] ?? null;
            if ($field === Field::MemberNumber && $numberColumn === null) {
                $numberColumn = $index;
            }
            if (in_array($field, [Field::FirstName, Field::LastName, Field::FullName], true)) {
                $nameColumns[] = $index;
            }
        }
        if ($numberColumn === null) {
            return $table;
        }

        $rows = [];
        $positions = [];
        foreach ($table->rows as $row) {
            $number = $this->text($row[$numberColumn]);
            $key = $this->mergeKey($row, $numberColumn, $nameColumns);
            if ($number === '' || !isset($positions[$key])) {
                if ($number !== '') {
                    $positions[$key] = count($rows);
                }
                $rows[] = $row;
                continue;
            }

            $merged = $rows[$positions[$key]];
            foreach ($row as $index => $cell) {
                if ($merged[$index] === '') {
                    $merged[$index] = $cell;
                }
            }
            $rows[$positions[$key]] = $merged;
        }

        return new Table($table->header, $rows);
    }

    /**
     * @param list<string|DateTimeImmutable> $row
     * @param list<int> $nameColumns
     */
    private function mergeKey(array $row, int $numberColumn, array $nameColumns): string
    {
        $parts = [$this->text($row[$numberColumn])];
        foreach ($nameColumns as $index) {
            $parts[] = mb_strtolower($this->text($row[$index]));
        }

        return implode("\0", $parts);
    }

    private function text(string|DateTimeImmutable $cell): string
    {
        return $cell instanceof DateTimeImmutable ? $cell->format('Y-m-d') : $cell;
    }
}
