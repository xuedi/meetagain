<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Entity\User;
use App\Service\Security\SecretBoxException;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Plugin\Association\Activity\Messages\RegisterChanged;
use Plugin\Association\Entity\Mandate;
use Plugin\Association\Entity\MandateChannel;
use Plugin\Association\Entity\MembershipType;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\RegisterImport;
use Plugin\Association\Import\Candidate;
use Plugin\Association\Import\Check;
use Plugin\Association\Import\Field;
use Plugin\Association\Import\Profile\Generic;
use Plugin\Association\Import\Profiles;
use Plugin\Association\Import\ReaderInterface;
use Plugin\Association\Import\RejectedException;
use Plugin\Association\Import\Report;
use Plugin\Association\Import\Stash;
use Plugin\Association\Import\Table;
use Plugin\Association\Repository\ChargeRepository;
use Plugin\Association\Repository\InvitationRepository;
use Plugin\Association\Repository\MandateRepository;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Repository\RegisterExportRepository;
use Plugin\Association\Repository\RegisterImportRepository;
use Plugin\Association\Repository\TermRepository;
use Plugin\Association\Security\FinanceCipher;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Translation\TranslatableMessage;

readonly class ImportService
{
    public const int MAX_BYTES = 2_097_152;
    public const int STASH_TTL_SECONDS = 86_400;
    public const int FILE_NAME_LENGTH = 191;
    public const int TYPE_NAME_LENGTH = 191;
    private const int LOG_CHUNK = 100;
    private const string DIRECTORY = 'import/association';
    private const string ID_PATTERN = '/^[a-f0-9]{32}$/';

    /**
     * @param iterable<ReaderInterface> $readers
     */
    public function __construct(
        #[Target('privateStorage')]
        private FilesystemOperator $storage,
        #[AutowireIterator(ReaderInterface::class)]
        private iterable $readers,
        private Profiles $profiles,
        private Check $check,
        private MembershipTypeService $types,
        private RegisterService $register,
        private RegisterImportRepository $imports,
        private MemberRepository $members,
        private TermRepository $terms,
        private InvitationRepository $invitations,
        private RegisterExportRepository $exports,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private FinanceCipher $cipher,
        private MandateService $mandateService,
        private MandateRepository $mandates,
        private ChargeRepository $charges,
    ) {}

    public function upload(Organization $organization, User $uploader, string $fileName, string $contents): Stash
    {
        if (strlen($contents) > self::MAX_BYTES) {
            throw new RejectedException('association_admin_import.error_too_large', ['%max%' => intdiv(self::MAX_BYTES, 1_048_576)]);
        }

        $table = $this->profiles->table($this->reader($contents)->read($contents));
        $profile = $this->profiles->detect($table);
        $table = $profile->normalise($table);
        $mapping = $this->profiles->suggest($profile, $table);
        $stash = new Stash(
            bin2hex(random_bytes(16)),
            (int) $organization->getId(),
            (int) $uploader->getId(),
            mb_substr(basename($fileName), 0, self::FILE_NAME_LENGTH),
            hash('sha256', $contents),
            $profile->getKey(),
            $this->clock->now()->getTimestamp(),
            $mapping,
            [],
            true,
        );
        $stash = $stash->withTypes($this->suggestTypes($organization, $stash, $table));

        $this->storage->write($this->filePath($stash->id), (string) $this->cipher->encrypt($contents));
        $this->storage->write($this->sidecarPath($stash->id), $stash->toJson());

        return $stash;
    }

    public function load(Organization $organization, User $user, string $id): ?Stash
    {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            return null;
        }
        try {
            $stash = Stash::fromJson($id, $this->storage->read($this->sidecarPath($id)));
            $hasFile = $this->contents($id) !== null;
        } catch (FilesystemException) {
            return null;
        }

        $isOwn = $stash !== null && $stash->organizationId === $organization->getId() && $stash->uploaderId === $user->getId();
        if (!$isOwn || !$hasFile || ($stash->createdAt + self::STASH_TTL_SECONDS) < $this->clock->now()->getTimestamp()) {
            return null;
        }

        return $stash;
    }

    public function table(Stash $stash): Table
    {
        $contents = (string) $this->contents($stash->id);
        $table = $this->profiles->table($this->reader($contents)->read($contents));

        return ($this->profiles->find($stash->profileKey) ?? new Generic())->normalise($table);
    }

    /**
     * @param list<Field> $mapping
     */
    public function saveMapping(Organization $organization, Stash $stash, array $mapping, bool $includeFormer): Stash
    {
        $stash = $stash->withMapping($mapping, $includeFormer, $stash->types);
        $stash = $stash->withTypes($this->suggestTypes($organization, $stash, $this->table($stash)));

        return $this->save($stash);
    }

    /**
     * @param array<string, string> $types
     */
    public function saveTypes(Stash $stash, array $types): Stash
    {
        return $this->save($stash->withTypes($types));
    }

    /**
     * @return array<string, int> source value => rows carrying it
     */
    public function typeValues(Stash $stash, Table $table): array
    {
        $column = $stash->column(Field::MembershipType);
        if ($column === null) {
            return [];
        }

        $counts = [];
        foreach ($table->rows as $row) {
            $value = trim(is_string($row[$column]) ? $row[$column] : '');
            if ($value !== '') {
                $counts[$value] = ($counts[$value] ?? 0) + 1;
            }
        }

        return $counts;
    }

    public function check(Organization $organization, Stash $stash): Report
    {
        return $this->check->run($organization, $this->table($stash), $stash->mapping, $stash->includeFormer);
    }

    public function commit(Organization $organization, Stash $stash, ?User $actor): ?RegisterImport
    {
        $report = $this->check($organization, $stash);
        $valid = $report->valid();
        if ($valid === []) {
            return null;
        }

        $batch = new RegisterImport(
            $organization,
            $this->clock->now(),
            $actor,
            (string) $actor?->getName(),
            $stash->profileKey,
            $stash->fileName,
            $stash->checksum,
        );
        $today = $this->register->today();
        $this->entityManager->wrapInTransaction(function () use ($organization, $stash, $report, $valid, $batch, $today): void {
            [$types, $created] = $this->resolveTypes($organization, $stash, $valid);
            $this->entityManager->persist($batch);
            $payers = [];
            foreach ($valid as $candidate) {
                $member = $candidate->member;
                $member->setMembershipType($types[$candidate->typeValue] ?? null);
                $member->setRegisterImport($batch);
                $payers[] = [$member, $member->getPayer()];
                $member->setPayer(null);
                if ($candidate->pseudonymise) {
                    $member->pseudonymise($today);
                }
                $this->entityManager->persist($member);
            }
            $this->entityManager->flush();

            foreach ($payers as [$member, $payer]) {
                $member->setPayer($payer);
            }
            $this->importFinance($valid, $batch);
            $batch->recordCounts(
                count($valid),
                count($report->rejected()) + $report->formerLeftOut,
                $report->pseudonymisedCount(),
                array_map(static fn(MembershipType $type): int => (int) $type->getId(), $created),
            );
            $this->entityManager->flush();
        });
        $this->discard($stash);

        $changes = [];
        foreach ($valid as $candidate) {
            $member = $candidate->member;
            $changes[] = [(int) $member->getId(), $member->getMemberNumber(), RegisterChanged::IMPORTED];
            if ($candidate->pseudonymise) {
                $changes[] = [(int) $member->getId(), $member->getMemberNumber(), RegisterChanged::PSEUDONYMISED];
            }
        }
        $this->logChanges($changes, $actor);

        return $batch;
    }

    public function undoRefusal(RegisterImport $batch): ?TranslatableMessage
    {
        if ($batch->getUndoneAt() !== null) {
            return new TranslatableMessage('association_admin_import.undo_refused_done');
        }

        $refusals = [
            'association_admin_import.undo_refused_account' => $this->members->findLinkedNumberInImport(...),
            'association_admin_import.undo_refused_term' => $this->terms->findMemberNumberInImport(...),
            'association_admin_import.undo_refused_invitation' => $this->invitations->findMemberNumberInImport(...),
            'association_admin_import.undo_refused_export' => $this->exports->findRequesterNumberInImport(...),
            'association_admin_import.undo_refused_payer' => $this->members->findPayeeNumberOutsideImport(...),
            'association_admin_import.undo_refused_charge' => $this->charges->findMemberNumberInImport(...),
            'association_admin_import.undo_refused_mandate' => $this->mandates->findUsedPayerNumberInImport(...),
        ];
        foreach ($refusals as $key => $find) {
            $number = $find($batch);
            if ($number !== null) {
                return new TranslatableMessage($key, ['%number%' => $number]);
            }
        }

        return null;
    }

    public function undo(RegisterImport $batch, ?User $actor): ?TranslatableMessage
    {
        $refusal = $this->undoRefusal($batch);
        if ($refusal !== null) {
            return $refusal;
        }

        $members = $this->members->findForImport($batch);
        $changes = [];
        foreach ($members as $member) {
            $changes[] = [(int) $member->getId(), $member->getMemberNumber(), RegisterChanged::IMPORT_UNDONE];
        }
        $this->entityManager->wrapInTransaction(function () use ($batch, $members): void {
            foreach ($this->mandates->findForImport($batch) as $mandate) {
                $this->entityManager->remove($mandate);
            }
            foreach ($members as $member) {
                $member->setPayer(null);
            }
            $this->entityManager->flush();
            foreach ($members as $member) {
                $this->entityManager->remove($member);
            }
            $this->entityManager->flush();
            foreach ($batch->getCreatedTypeIds() as $typeId) {
                $type = $this->types->find($batch->getOrganization(), $typeId);
                if ($type !== null) {
                    $this->types->delete($type);
                }
            }
            $batch->markUndone($this->clock->now());
            $this->entityManager->flush();
        });

        $this->logChanges($changes, $actor);

        return null;
    }

    /**
     * @return list<RegisterImport>
     */
    public function logOf(Organization $organization): array
    {
        return $this->imports->findForOrganization($organization);
    }

    public function find(Organization $organization, int $id): ?RegisterImport
    {
        return $this->imports->findOneOfOrganization($organization, $id);
    }

    public function discard(Stash $stash): void
    {
        $this->storage->delete($this->filePath($stash->id));
        $this->storage->delete($this->sidecarPath($stash->id));
    }

    public function sweepExpired(): int
    {
        $cutoff = $this->clock->now()->getTimestamp() - self::STASH_TTL_SECONDS;
        $deleted = 0;
        foreach ($this->storage->listContents(self::DIRECTORY, false) as $item) {
            if ($item instanceof FileAttributes && ($item->lastModified() ?? 0) < $cutoff) {
                $this->storage->delete($item->path());
                ++$deleted;
            }
        }

        return $deleted;
    }

    /**
     * @return array<string, string>
     */
    private function suggestTypes(Organization $organization, Stash $stash, Table $table): array
    {
        $existing = [];
        foreach ($this->types->choosable($organization, null) as $type) {
            $existing[mb_strtolower(trim($type->getName()))] = (string) $type->getId();
        }

        $types = [];
        foreach (array_keys($this->typeValues($stash, $table)) as $value) {
            $value = (string) $value;
            $types[$value] = $stash->types[$value] ?? $existing[mb_strtolower($value)] ?? Stash::TYPE_NEW;
        }

        return $types;
    }

    /**
     * @param list<array{int, int, string}> $changes member id, member number, change
     */
    private function logChanges(array $changes, ?User $actor): void
    {
        $actorId = $actor?->getId();
        foreach (array_chunk($changes, self::LOG_CHUNK) as $chunk) {
            $this->entityManager->clear();
            $actor = $actorId === null ? null : $this->entityManager->find(User::class, $actorId);
            foreach ($chunk as [$memberId, $memberNumber, $change]) {
                $this->register->logChangeFor($memberId, $memberNumber, $change, $actor);
            }
        }
        $this->entityManager->clear();
    }

    /**
     * @param list<Candidate> $valid
     * @return array{array<string, ?MembershipType>, list<MembershipType>} the type per source value, then the types created
     */
    private function resolveTypes(Organization $organization, Stash $stash, array $valid): array
    {
        $now = $this->clock->now();
        $types = [];
        $created = [];
        foreach ($valid as $candidate) {
            $value = $candidate->typeValue;
            if ($value === '' || array_key_exists($value, $types)) {
                continue;
            }

            $target = $stash->types[$value] ?? Stash::TYPE_NONE;
            if ($target === Stash::TYPE_NEW) {
                $type = new MembershipType($organization, $now);
                $type->setName(mb_substr($value, 0, self::TYPE_NAME_LENGTH));
                $this->entityManager->persist($type);
                $types[$value] = $type;
                $created[] = $type;
                continue;
            }
            $types[$value] = $target === Stash::TYPE_NONE ? null : $this->types->find($organization, (int) $target);
        }

        return [$types, $created];
    }

    /**
     * @param list<Candidate> $valid
     */
    private function importFinance(array $valid, RegisterImport $batch): void
    {
        $taken = [];
        $mandated = [];
        foreach ($valid as $candidate) {
            if ($candidate->pseudonymise) {
                continue;
            }
            $member = $candidate->member;
            $this->cipher->setBirthDate($member, $candidate->birthDate);
            $data = $candidate->mandate;
            $payer = $member->getPayer() ?? $member;
            if ($data === null || isset($mandated[spl_object_id($payer)])) {
                continue;
            }
            $reference = $data['reference'];
            $isTaken = $reference === null || isset($taken[$reference]) || $this->mandates->findOneByReference($member->getOrganization(), $reference) !== null;
            if ($isTaken) {
                $reference = $this->mandateService->nextReference($payer);
            }
            if (isset($taken[$reference])) {
                $reference = sprintf('%s-R%d', $reference, $candidate->row);
            }
            $mandate = new Mandate($payer, $reference, $data['signedOn'], MandateChannel::Paper, $this->clock->now());
            $mandate->setHolder($data['holder'] ?? $payer->getDisplayName());
            $this->cipher->setIban($mandate, $data['iban']);
            $mandate->setBic($data['bic']);
            $mandate->setRegisterImport($batch);
            $this->entityManager->persist($mandate);
            $taken[$reference] = true;
            $mandated[spl_object_id($payer)] = true;
        }
    }

    private function contents(string $id): ?string
    {
        try {
            return $this->cipher->decrypt($this->storage->read($this->filePath($id)));
        } catch (SecretBoxException|FilesystemException) {
            return null;
        }
    }

    private function save(Stash $stash): Stash
    {
        $this->storage->write($this->sidecarPath($stash->id), $stash->toJson());

        return $stash;
    }

    private function reader(string $contents): ReaderInterface
    {
        foreach ($this->readers as $reader) {
            if ($reader->supports($contents)) {
                return $reader;
            }
        }

        throw new RejectedException('association_admin_import.error_unreadable');
    }

    private function filePath(string $id): string
    {
        return self::DIRECTORY . '/' . $id . '.upload';
    }

    private function sidecarPath(string $id): string
    {
        return self::DIRECTORY . '/' . $id . '.json';
    }
}
