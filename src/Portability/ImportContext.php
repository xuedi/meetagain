<?php declare(strict_types=1);

namespace App\Portability;

use App\Entity\Image;
use App\Entity\User;
use App\Enum\ImageType;
use RuntimeException;

class ImportContext
{
    /** @var array<class-string, array<array-key, object>> */
    private array $refs = [];

    /** @var array<string, array<int, int>> */
    private array $items = [];

    /** @var array<string, array<int, int>> */
    private array $ids = [];

    /** @var array<string, array<string, int>> */
    private array $counts = [];

    /** @var array<int, true> */
    private array $matchedUsers = [];

    /** @var array<string, Image> */
    private array $importedImages = [];

    /**
     * @param array<string, array{attribution?: string|null, attribution_not_required?: bool}> $imageAttributions
     * @param array<array-key, mixed> $archive
     * @param array<string, Image> $releasedImages
     */
    public function __construct(
        private readonly ImageImporter $imageImporter,
        private readonly string $extractedArchiveDir,
        private readonly User $systemUser,
        private readonly array $imageAttributions = [],
        private readonly array $archive = [],
        private readonly bool $dryRun = false,
        private readonly array $releasedImages = [],
    ) {}

    public function importImage(mixed $archiveRelativePath, ImageType $type, ?User $uploader = null): ?Image
    {
        if (!is_string($archiveRelativePath) || $archiveRelativePath === '') {
            return null;
        }

        if (isset($this->importedImages[$archiveRelativePath])) {
            return $this->creditUploader($this->importedImages[$archiveRelativePath], $uploader);
        }

        $released = $this->releasedImages[(string) $this->archivedImageName($archiveRelativePath)] ?? null;
        if ($released instanceof Image) {
            $this->importedImages[$archiveRelativePath] = $released;

            return $this->creditUploader($released, $uploader);
        }

        $imagePath = $this->resolveArchivePath($archiveRelativePath);

        $attribution = $this->imageAttributions[$archiveRelativePath] ?? [];

        $image = $this->imageImporter->import(
            $imagePath,
            $type,
            $this->creditable($uploader) ?? $this->systemUser,
            $attribution['attribution'] ?? null,
            $attribution['attribution_not_required'] ?? false,
            !$this->dryRun,
        );
        if (!$image instanceof Image) {
            return null;
        }

        $this->importedImages[$archiveRelativePath] = $image;

        return $this->creditUploader($image, $uploader);
    }

    public function isDryRun(): bool
    {
        return $this->dryRun;
    }

    public function archivedFile(mixed $archiveRelativePath, int $maxBytes): ?string
    {
        if (!is_string($archiveRelativePath) || !str_starts_with($archiveRelativePath, ZipImageWriter::FILES)) {
            return null;
        }
        $path = $this->resolveArchivePath($archiveRelativePath);
        if (!is_file($path) || is_link($path) || filesize($path) > $maxBytes) {
            return null;
        }
        $contents = file_get_contents($path);

        return $contents === false ? null : $contents;
    }

    public function archivedImageName(mixed $archiveRelativePath): ?string
    {
        return is_string($archiveRelativePath) && $archiveRelativePath !== '' ? $this->imageImporter->archivedName($archiveRelativePath) : null;
    }

    public function getSystemUser(): User
    {
        return $this->systemUser;
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    public function archiveRows(string $key): array
    {
        $rows = $this->archive[$key] ?? null;
        if (!is_array($rows)) {
            return [];
        }

        $arrays = array_filter($rows, is_array(...));

        return array_values($arrays);
    }

    /**
     * @param class-string $class
     */
    public function mapRef(string $class, int|string $ref, object $entity): void
    {
        $this->refs[$class][$ref] = $entity;
    }

    public function mapUser(string $email, User $user, bool $created): void
    {
        $this->mapRef(User::class, $email, $user);
        if (!$created) {
            $this->matchedUsers[spl_object_id($user)] = true;
        }
    }

    public function namesMatchedUser(mixed $email): bool
    {
        $user = $this->resolveRef(User::class, $email);

        return $user instanceof User && $this->isMatchedUser($user);
    }

    public function resolveCreatedUser(mixed $email): ?User
    {
        return $this->namesMatchedUser($email) ? null : $this->resolveRef(User::class, $email);
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T|null
     */
    public function resolveRef(string $class, mixed $ref): ?object
    {
        if (!is_int($ref) && !is_string($ref)) {
            return null;
        }

        $entity = $this->refs[$class][$ref] ?? null;

        return $entity instanceof $class ? $entity : null;
    }

    /**
     * @param array<int, int> $refToItemId
     */
    public function mapItems(string $itemType, array $refToItemId): void
    {
        $this->items[$itemType] = $refToItemId;
    }

    public function knowsItemType(string $itemType): bool
    {
        return isset($this->items[$itemType]);
    }

    public function resolveItem(string $itemType, mixed $ref): ?int
    {
        if (!is_int($ref) && !is_string($ref)) {
            return null;
        }

        return $this->items[$itemType][(int) $ref] ?? null;
    }

    /**
     * @param array<int, int> $refToId
     */
    public function mapIds(string $kind, array $refToId): void
    {
        $this->ids[$kind] = $refToId + ($this->ids[$kind] ?? []);
    }

    public function resolveId(string $kind, mixed $ref): ?int
    {
        if (!is_int($ref) && !is_string($ref)) {
            return null;
        }

        return $this->ids[$kind][(int) $ref] ?? null;
    }

    public function count(string $kind, Outcome $outcome, int $rows = 1): void
    {
        if ($rows === 0) {
            return;
        }

        $this->counts[$kind][$outcome->value] = ($this->counts[$kind][$outcome->value] ?? 0) + $rows;
    }

    /**
     * @param list<string> $missingPlugins
     */
    public function toSummary(array $missingPlugins = [], int $weeksShifted = 0, bool $siteApplied = false): ImportSummary
    {
        return new ImportSummary($this->counts, $missingPlugins, $weeksShifted, $siteApplied);
    }

    private function isMatchedUser(User $user): bool
    {
        return isset($this->matchedUsers[spl_object_id($user)]);
    }

    private function resolveArchivePath(string $relativePath): string
    {
        if (str_contains($relativePath, "\0") || str_contains($relativePath, '..') || str_starts_with($relativePath, '/')) {
            throw new RuntimeException('The archive names a file outside itself: ' . $relativePath);
        }

        $path = $this->extractedArchiveDir . '/' . $relativePath;

        $root = realpath($this->extractedArchiveDir);
        $resolved = $root === false ? false : realpath($path);
        if ($resolved !== false && !str_starts_with($resolved, $root . '/')) {
            throw new RuntimeException('The archive links to a file outside itself: ' . $relativePath);
        }

        return $path;
    }

    private function creditable(?User $uploader): ?User
    {
        return $uploader instanceof User && !$this->isMatchedUser($uploader) ? $uploader : null;
    }

    private function creditUploader(Image $image, ?User $uploader): Image
    {
        $credited = $this->creditable($uploader);
        if ($credited !== null && $image->getUploader() === $this->systemUser) {
            $image->setUploader($credited);
        }

        return $image;
    }
}
