<?php declare(strict_types=1);

namespace Plugin\Association\Portability;

use App\Entity\User;
use App\Portability\ImageWriterInterface;
use App\Portability\ImportContext;
use App\Portability\Outcome;
use App\Portability\PluginSectionInterface;
use App\Portability\PurgeContext;
use App\Portability\Scope;
use App\Publisher\PluginSettings\Resolver;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Plugin\Association\Entity\Bulletin;
use Plugin\Association\Entity\BulletinKind;
use Plugin\Association\Entity\Bylaws;
use Plugin\Association\Entity\ExitReason;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\MembershipType;
use Plugin\Association\Entity\Office;
use Plugin\Association\Entity\OfficeAccess;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Term;
use Plugin\Association\Entity\TermEndReason;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Kernel;
use Plugin\Association\Repository\BulletinRepository;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Repository\TermRepository;
use Plugin\Association\Service\BylawsService;
use Plugin\Association\Service\MembershipTypeService;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\ScopePurger;

readonly class RegisterSection implements PluginSectionInterface
{
    public const string KIND_ORGANIZATION = 'association_organization';
    public const string KIND_BYLAWS = 'association_bylaws';
    public const string KIND_TYPES = 'association_membership_types';
    public const string KIND_MEMBERS = 'association_members';
    public const string KIND_ACCOUNT_LINKS = 'association_account_links';
    public const string KIND_OFFICES = 'association_offices';
    public const string KIND_TERMS = 'association_terms';
    public const string KIND_BULLETINS = 'association_bulletins';

    private const string DATE = '!Y-m-d';

    public function __construct(
        private OrganizationService $organizations,
        private BylawsService $bylaws,
        private MembershipTypeService $types,
        private MemberRepository $members,
        private OfficeService $offices,
        private TermRepository $terms,
        private BulletinRepository $bulletins,
        private PrivacyRecords $privacyRecords,
        private ScopePurger $purger,
        private Resolver $resolver,
        private EntityManagerInterface $em,
    ) {}

    #[Override]
    public function getKey(): string
    {
        return Kernel::KEY;
    }

    #[Override]
    public function getOrder(): int
    {
        return 100;
    }

    #[Override]
    public function getPluginKey(): string
    {
        return Kernel::KEY;
    }

    #[Override]
    public function getKindLabels(): array
    {
        return [
            self::KIND_ORGANIZATION => 'association_portability.kind_organization',
            self::KIND_BYLAWS => 'association_portability.kind_bylaws',
            self::KIND_TYPES => 'association_portability.kind_membership_types',
            self::KIND_MEMBERS => 'association_portability.kind_members',
            self::KIND_ACCOUNT_LINKS => 'association_portability.kind_account_links',
            self::KIND_OFFICES => 'association_portability.kind_offices',
            self::KIND_TERMS => 'association_portability.kind_terms',
            self::KIND_BULLETINS => 'association_portability.kind_bulletins',
            PrivacyRecords::KIND_NOTICES => 'association_portability.kind_privacy_notices',
            PrivacyRecords::KIND_EXPORTS => 'association_portability.kind_register_exports',
        ];
    }

    #[Override]
    public function export(Scope $scope, ImageWriterInterface $images): array
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return [];
        }

        return [
            'organization' => [[
                'name' => $organization->getName(),
                'seat' => $organization->getSeat(),
                'register_court' => $organization->getRegisterCourt(),
                'register_number' => $organization->getRegisterNumber(),
                'jurisdiction' => $organization->getJurisdiction(),
                ...$this->privacyRecords->settings($organization),
                'created_at' => $organization->getCreatedAt()->format(DateTimeInterface::ATOM),
            ]],
            'bylaws' => array_map(static fn(Bylaws $version): array => [
                'label' => $version->getLabel(),
                'adopted_on' => $version->getAdoptedOn()->format('Y-m-d'),
                'in_force_on' => $version->getInForceOn()?->format('Y-m-d'),
                'parameters' => $version->getParameterData(),
                'created_at' => $version->getCreatedAt()->format(DateTimeInterface::ATOM),
            ], array_reverse($this->bylaws->versions($organization))),
            'membership_types' => array_map(static fn(MembershipType $type): array => [
                'ref' => $type->getId(),
                'name' => $type->getName(),
                'archived' => $type->isArchived(),
                'voting_right' => $type->hasVotingRight(),
                'created_at' => $type->getCreatedAt()->format(DateTimeInterface::ATOM),
            ], $this->typesById($organization)),
            'members' => array_map(fn(Member $member): array => $this->memberRow($member, $scope), $this->members->findForOrganization($organization)),
            'offices' => array_map(static fn(Office $office): array => [
                'ref' => $office->getId(),
                'name' => $office->getName(),
                'seats' => $office->getSeats(),
                'board' => $office->isBoard(),
                'access' => $office->getAccess()->value,
                'term_years' => $office->getTermYears(),
                'position' => $office->getPosition(),
                'archived' => $office->isArchived(),
                'created_at' => $office->getCreatedAt()->format(DateTimeInterface::ATOM),
            ], $this->offices->all($organization)),
            'terms' => array_map(static fn(Term $term): array => [
                'ref' => $term->getId(),
                'office_ref' => $term->getOffice()->getId(),
                'member_ref' => $term->getMember()->getId(),
                'starts_on' => $term->getStartsOn()->format('Y-m-d'),
                'planned_end_on' => $term->getPlannedEndOn()?->format('Y-m-d'),
                'ended_on' => $term->getEndedOn()?->format('Y-m-d'),
                'end_reason' => $term->getEndReason()?->value,
                'created_at' => $term->getCreatedAt()->format(DateTimeInterface::ATOM),
            ], $this->terms->findForOrganization($organization)),
            'bulletins' => array_map(static fn(Bulletin $bulletin): array => [
                'kind' => $bulletin->getKind()->value,
                'held_on' => $bulletin->getHeldOn()?->format('Y-m-d'),
                'title' => $bulletin->getTitle(),
                'body' => $bulletin->getBody(),
                'published_on' => $bulletin->getPublishedOn()->format('Y-m-d'),
                'created_at' => $bulletin->getCreatedAt()->format(DateTimeInterface::ATOM),
            ], array_reverse($this->bulletins->findForOrganization($organization))),
            ...$this->privacyRecords->export($organization),
        ];
    }

    #[Override]
    public function import(array $rows, ImportContext $context): void
    {
        $organizationRow = $this->rowsOf($rows, 'organization')[0] ?? null;
        if ($organizationRow === null) {
            return;
        }

        $organization = $this->organizations->current();
        if ($organization === null) {
            $organization = $this->organizations->currentOrNew();
            $organization->setName((string) ($organizationRow['name'] ?? ''));
            $organization->setSeat($this->text($organizationRow['seat'] ?? null));
            $organization->setRegisterCourt($this->text($organizationRow['register_court'] ?? null));
            $organization->setRegisterNumber($this->text($organizationRow['register_number'] ?? null));
            $organization->setJurisdiction((string) ($organizationRow['jurisdiction'] ?? ''));
            $this->privacyRecords->applySettings($organization, $organizationRow);
            $this->em->persist($organization);
            $context->count(self::KIND_ORGANIZATION, Outcome::Created);
        } else {
            $context->count(self::KIND_ORGANIZATION, Outcome::Matched);
        }

        foreach ($this->rowsOf($rows, 'bylaws') as $row) {
            $this->importBylaws($row, $organization, $context);
        }
        foreach ($this->rowsOf($rows, 'membership_types') as $row) {
            $this->importType($row, $organization, $context);
        }

        $numbers = [];
        $byNumber = [];
        $accounts = $organization->getId() === null ? [] : $this->members->findLinkedUserIds($organization);
        $created = [];
        foreach ($this->rowsOf($rows, 'members') as $row) {
            $member = $this->importMember($row, $organization, $context, $numbers, $accounts, $byNumber);
            if ($member !== null) {
                $created[] = [$member, $row];
            }
        }
        foreach ($created as [$member, $row]) {
            $payer = $context->resolveRef(Member::class, $row['payer_ref'] ?? null);
            if ($payer !== null && $payer !== $member && $payer->getPayer() === null) {
                $member->setPayer($payer);
            }
        }

        foreach ($this->rowsOf($rows, 'offices') as $row) {
            $this->importOffice($row, $organization, $context);
        }
        foreach ($this->rowsOf($rows, 'terms') as $row) {
            $this->importTerm($row, $context);
        }

        $bulletins = [];
        foreach ($organization->getId() === null ? [] : $this->bulletins->findForOrganization($organization) as $bulletin) {
            $bulletins[$this->bulletinKey($bulletin->getKind()->value, $bulletin->getPublishedOn()->format('Y-m-d'), $bulletin->getTitle())] = true;
        }
        foreach ($this->rowsOf($rows, 'bulletins') as $row) {
            $this->importBulletin($row, $organization, $context, $bulletins);
        }

        $this->privacyRecords->import($rows, $organization, $context, $byNumber);
    }

    #[Override]
    public function purge(PurgeContext $context): void
    {
        $this->purger->purge($this->resolver->resolveScopeId());
    }

    /**
     * @return array<string, mixed>
     */
    private function memberRow(Member $member, Scope $scope): array
    {
        $user = $member->getUser();
        $account = null;
        if ($user instanceof User && isset($scope->users[(int) $user->getId()])) {
            $account = $user->getEmail();
        }

        return [
            'ref' => $member->getId(),
            'member_number' => $member->getMemberNumber(),
            'first_name' => $member->getFirstName(),
            'last_name' => $member->getLastName(),
            'email' => $member->getEmail(),
            'phone' => $member->getPhone(),
            'street' => $member->getStreet(),
            'postal_code' => $member->getPostalCode(),
            'city' => $member->getCity(),
            'membership_type_ref' => $member->getMembershipType()?->getId(),
            'joined_on' => $member->getJoinedOn()->format('Y-m-d'),
            'notice_received_on' => $member->getNoticeReceivedOn()?->format('Y-m-d'),
            'exit_on' => $member->getExitOn()?->format('Y-m-d'),
            'exit_reason' => $member->getExitReason()?->value,
            'payer_ref' => $member->getPayer()?->getId(),
            'listing_consent_on' => $member->getListingConsentOn()?->format('Y-m-d'),
            'photo_consent_on' => $member->getPhotoConsentOn()?->format('Y-m-d'),
            'publication_consent_on' => $member->getPublicationConsentOn()?->format('Y-m-d'),
            'privacy_notice_given_on' => $member->getPrivacyNoticeGivenOn()?->format('Y-m-d'),
            'pseudonymised_on' => $member->getPseudonymisedOn()?->format('Y-m-d'),
            'account' => $account,
            'created_at' => $member->getCreatedAt()->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importBylaws(array $row, Organization $organization, ImportContext $context): void
    {
        $label = (string) ($row['label'] ?? '');
        $adoptedOn = $this->date($row['adopted_on'] ?? null);
        if ($label === '' || $adoptedOn === null) {
            $context->count(self::KIND_BYLAWS, Outcome::Dropped);

            return;
        }

        foreach ($organization->getId() === null ? [] : $this->bylaws->versions($organization) as $version) {
            if ($version->getLabel() === $label && $version->getAdoptedOn()->format('Y-m-d') === $adoptedOn->format('Y-m-d')) {
                $context->count(self::KIND_BYLAWS, Outcome::Matched);

                return;
            }
        }

        $parameters = Parameters::fromArray(is_array($row['parameters'] ?? null) ? $row['parameters'] : [], $this->bylaws->rulebook($organization)->defaults());
        if ($this->bylaws->violations($organization, $parameters) !== []) {
            $context->count(self::KIND_BYLAWS, Outcome::Dropped);

            return;
        }

        $version = new Bylaws($organization, $parameters, $this->timestamp($row['created_at'] ?? null));
        $version->setLabel($label);
        $version->setAdoptedOn($adoptedOn);
        $version->setInForceOn($this->date($row['in_force_on'] ?? null));
        $this->em->persist($version);
        $context->count(self::KIND_BYLAWS, Outcome::Created);
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importType(array $row, Organization $organization, ImportContext $context): void
    {
        $name = (string) ($row['name'] ?? '');
        $ref = $row['ref'] ?? null;
        if ($name === '' || !is_int($ref) && !is_string($ref)) {
            $context->count(self::KIND_TYPES, Outcome::Dropped);

            return;
        }

        foreach ($organization->getId() === null ? [] : $this->types->all($organization) as $type) {
            if ($type->getName() === $name) {
                $context->mapRef(MembershipType::class, $ref, $type);
                $context->count(self::KIND_TYPES, Outcome::Matched);

                return;
            }
        }

        $type = new MembershipType($organization, $this->timestamp($row['created_at'] ?? null));
        $type->setName($name);
        $type->setArchived((bool) ($row['archived'] ?? false));
        $type->setVotingRight((bool) ($row['voting_right'] ?? true));
        $this->em->persist($type);
        $context->mapRef(MembershipType::class, $ref, $type);
        $context->count(self::KIND_TYPES, Outcome::Created);
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importOffice(array $row, Organization $organization, ImportContext $context): void
    {
        $name = (string) ($row['name'] ?? '');
        $ref = $row['ref'] ?? null;
        if ($name === '' || !is_int($ref) && !is_string($ref)) {
            $context->count(self::KIND_OFFICES, Outcome::Dropped);

            return;
        }

        foreach ($organization->getId() === null ? [] : $this->offices->all($organization) as $office) {
            if ($office->getName() === $name) {
                $context->mapRef(Office::class, $ref, $office);
                $context->count(self::KIND_OFFICES, Outcome::Matched);

                return;
            }
        }

        $office = new Office($organization, $this->timestamp($row['created_at'] ?? null));
        $office->setName($name);
        $office->setSeats(max(1, (int) ($row['seats'] ?? 1)));
        $office->setBoard((bool) ($row['board'] ?? false));
        $office->setAccess(OfficeAccess::tryFrom((string) ($row['access'] ?? '')) ?? OfficeAccess::None);
        $termYears = $row['term_years'] ?? null;
        $office->setTermYears(is_int($termYears) && $termYears > 0 ? $termYears : null);
        $office->setPosition((int) ($row['position'] ?? 0));
        $office->setArchived((bool) ($row['archived'] ?? false));
        $this->em->persist($office);
        $context->mapRef(Office::class, $ref, $office);
        $context->count(self::KIND_OFFICES, Outcome::Created);
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function importTerm(array $row, ImportContext $context): void
    {
        $office = $context->resolveRef(Office::class, $row['office_ref'] ?? null);
        $member = $context->resolveRef(Member::class, $row['member_ref'] ?? null);
        $startsOn = $this->date($row['starts_on'] ?? null);
        if ($office === null || $member === null || $startsOn === null) {
            $context->count(self::KIND_TERMS, Outcome::Dropped);

            return;
        }

        if ($office->getId() !== null && $member->getId() !== null) {
            foreach ($this->offices->terms($office) as $existing) {
                if ($existing->getMember() === $member && $existing->getStartsOn()->format('Y-m-d') === $startsOn->format('Y-m-d')) {
                    $this->mapTerm($row, $existing, $context);
                    $context->count(self::KIND_TERMS, Outcome::Matched);

                    return;
                }
            }
        }

        $term = new Term($office, $member, $startsOn, $this->timestamp($row['created_at'] ?? null));
        $term->setPlannedEndOn($this->date($row['planned_end_on'] ?? null));
        $endedOn = $this->date($row['ended_on'] ?? null);
        $reason = TermEndReason::tryFrom((string) ($row['end_reason'] ?? ''));
        if ($endedOn !== null && $reason !== null) {
            $term->end($endedOn, $reason);
        }
        $this->em->persist($term);
        $this->mapTerm($row, $term, $context);
        $context->count(self::KIND_TERMS, Outcome::Created);
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function mapTerm(array $row, Term $term, ImportContext $context): void
    {
        $ref = $row['ref'] ?? null;
        if (is_int($ref) || is_string($ref)) {
            $context->mapRef(Term::class, $ref, $term);
        }
    }

    /**
     * @param array<array-key, mixed> $row
     * @param array<int, true> $numbers
     * @param array<int> $accounts
     * @param array<int, Member> $byNumber
     */
    private function importMember(array $row, Organization $organization, ImportContext $context, array &$numbers, array &$accounts, array &$byNumber): ?Member
    {
        $number = $row['member_number'] ?? null;
        $ref = $row['ref'] ?? null;
        $joinedOn = $this->date($row['joined_on'] ?? null);
        $firstName = (string) ($row['first_name'] ?? '');
        $lastName = (string) ($row['last_name'] ?? '');
        $pseudonymisedOn = $this->date($row['pseudonymised_on'] ?? null);
        $isNameless = $lastName === '' && $pseudonymisedOn === null;
        if (!is_int($number) || $number < 1 || isset($numbers[$number]) || !is_int($ref) && !is_string($ref) || $joinedOn === null || $isNameless) {
            $context->count(self::KIND_MEMBERS, Outcome::Dropped);

            return null;
        }

        $existing = $organization->getId() === null ? null : $this->members->findOneByNumber($organization, $number);
        if ($existing !== null) {
            $byNumber[$number] = $existing;
            $context->mapRef(Member::class, $ref, $existing);
            $context->count(self::KIND_MEMBERS, Outcome::Matched);

            return null;
        }

        $numbers[$number] = true;
        $member = new Member($organization, $number, $this->timestamp($row['created_at'] ?? null));
        $member->setFirstName($firstName);
        $member->setLastName($lastName);
        $member->setEmail($this->text($row['email'] ?? null));
        $member->setPhone($this->text($row['phone'] ?? null));
        $member->setStreet($this->text($row['street'] ?? null));
        $member->setPostalCode($this->text($row['postal_code'] ?? null));
        $member->setCity($this->text($row['city'] ?? null));
        $member->setJoinedOn($joinedOn);
        $member->setMembershipType($context->resolveRef(MembershipType::class, $row['membership_type_ref'] ?? null));
        $member->setListingConsentOn($this->date($row['listing_consent_on'] ?? null));
        $member->setPhotoConsentOn($this->date($row['photo_consent_on'] ?? null));
        $member->setPublicationConsentOn($this->date($row['publication_consent_on'] ?? null));
        $member->setPrivacyNoticeGivenOn($this->date($row['privacy_notice_given_on'] ?? null));
        $member->restorePseudonymisedOn($pseudonymisedOn);

        $exitOn = $this->date($row['exit_on'] ?? null);
        $reason = ExitReason::tryFrom((string) ($row['exit_reason'] ?? ''));
        $noticeReceivedOn = $this->date($row['notice_received_on'] ?? null);
        if ($exitOn !== null && $reason === ExitReason::Notice && $noticeReceivedOn !== null) {
            $member->recordNotice($noticeReceivedOn, $exitOn);
        } elseif ($exitOn !== null && $reason !== null) {
            $member->recordExit($exitOn, $reason);
        }

        if ($pseudonymisedOn === null) {
            $this->linkAccount($member, $row['account'] ?? null, $context, $accounts);
        }
        $byNumber[$number] = $member;
        $this->em->persist($member);
        $context->mapRef(Member::class, $ref, $member);
        $context->count(self::KIND_MEMBERS, Outcome::Created);

        return $member;
    }

    /**
     * @param array<int> $accounts
     */
    private function linkAccount(Member $member, mixed $email, ImportContext $context, array &$accounts): void
    {
        if ($email === null) {
            return;
        }

        if ($context->namesMatchedUser($email)) {
            $context->count(self::KIND_ACCOUNT_LINKS, Outcome::Withheld);

            return;
        }

        $user = $context->resolveRef(User::class, $email);
        if ($user === null || in_array((int) $user->getId(), $accounts, true)) {
            $context->count(self::KIND_ACCOUNT_LINKS, Outcome::Dropped);

            return;
        }

        $accounts[] = (int) $user->getId();
        $member->setUser($user);
        $context->count(self::KIND_ACCOUNT_LINKS, Outcome::Created);
    }

    /**
     * @param array<array-key, mixed> $row
     * @param array<string, true> $known
     */
    private function importBulletin(array $row, Organization $organization, ImportContext $context, array &$known): void
    {
        $kind = BulletinKind::tryFrom((string) ($row['kind'] ?? ''));
        $publishedOn = $this->date($row['published_on'] ?? null);
        $title = (string) ($row['title'] ?? '');
        if ($kind === null || $publishedOn === null || $title === '') {
            $context->count(self::KIND_BULLETINS, Outcome::Dropped);

            return;
        }

        $key = $this->bulletinKey($kind->value, $publishedOn->format('Y-m-d'), $title);
        if (isset($known[$key])) {
            $context->count(self::KIND_BULLETINS, Outcome::Matched);

            return;
        }

        $known[$key] = true;
        $bulletin = new Bulletin($organization, null, $this->timestamp($row['created_at'] ?? null));
        $bulletin->setKind($kind);
        $bulletin->setHeldOn($kind === BulletinKind::GeneralMeeting ? $this->date($row['held_on'] ?? null) : null);
        $bulletin->setTitle($title);
        $bulletin->setBody((string) ($row['body'] ?? ''));
        $bulletin->setPublishedOn($publishedOn);
        $this->em->persist($bulletin);
        $context->count(self::KIND_BULLETINS, Outcome::Created);
    }

    private function bulletinKey(string $kind, string $publishedOn, string $title): string
    {
        return $kind . '|' . $publishedOn . '|' . $title;
    }

    /**
     * @return list<MembershipType>
     */
    private function typesById(Organization $organization): array
    {
        $types = $this->types->all($organization);
        usort($types, static fn(MembershipType $a, MembershipType $b): int => (int) $a->getId() <=> (int) $b->getId());

        return $types;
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
