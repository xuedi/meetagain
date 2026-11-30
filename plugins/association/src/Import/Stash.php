<?php declare(strict_types=1);

namespace Plugin\Association\Import;

use JsonException;

final readonly class Stash
{
    public const string TYPE_NEW = 'new';
    public const string TYPE_NONE = 'none';

    /**
     * @param list<Field> $mapping
     * @param array<string, string> $types source value => type id, TYPE_NEW or TYPE_NONE
     */
    public function __construct(
        public string $id,
        public int $organizationId,
        public int $uploaderId,
        public string $fileName,
        public string $checksum,
        public string $profileKey,
        public int $createdAt,
        public array $mapping,
        public array $types,
        public bool $includeFormer,
    ) {}

    public static function fromJson(string $id, string $json): ?self
    {
        try {
            $data = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!is_array($data)) {
            return null;
        }

        $mapping = [];
        foreach ((array) ($data['mapping'] ?? []) as $value) {
            $mapping[] = Field::tryFrom((string) $value) ?? Field::Ignore;
        }
        $types = [];
        foreach ((array) ($data['types'] ?? []) as $source => $target) {
            $types[(string) $source] = (string) $target;
        }

        return new self(
            $id,
            (int) ($data['organization'] ?? 0),
            (int) ($data['uploader'] ?? 0),
            (string) ($data['fileName'] ?? ''),
            (string) ($data['checksum'] ?? ''),
            (string) ($data['profile'] ?? ''),
            (int) ($data['createdAt'] ?? 0),
            $mapping,
            $types,
            (bool) ($data['includeFormer'] ?? true),
        );
    }

    public function toJson(): string
    {
        return json_encode([
            'organization' => $this->organizationId,
            'uploader' => $this->uploaderId,
            'fileName' => $this->fileName,
            'checksum' => $this->checksum,
            'profile' => $this->profileKey,
            'createdAt' => $this->createdAt,
            'mapping' => array_map(static fn(Field $field): string => $field->value, $this->mapping),
            'types' => $this->types,
            'includeFormer' => $this->includeFormer,
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<Field> $mapping
     * @param array<string, string> $types
     */
    public function withMapping(array $mapping, bool $includeFormer, array $types): self
    {
        return new self(
            $this->id,
            $this->organizationId,
            $this->uploaderId,
            $this->fileName,
            $this->checksum,
            $this->profileKey,
            $this->createdAt,
            $mapping,
            $types,
            $includeFormer,
        );
    }

    /**
     * @param array<string, string> $types
     */
    public function withTypes(array $types): self
    {
        return $this->withMapping($this->mapping, $this->includeFormer, $types);
    }

    public function column(Field $field): ?int
    {
        foreach ($this->mapping as $index => $mapped) {
            if ($mapped === $field) {
                return $index;
            }
        }

        return null;
    }
}
