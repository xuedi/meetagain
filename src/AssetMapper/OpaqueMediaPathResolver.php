<?php declare(strict_types=1);

namespace App\AssetMapper;

use Symfony\Component\AssetMapper\AssetMapperRepository;
use Symfony\Component\AssetMapper\Path\PublicAssetsPathResolverInterface;

final readonly class OpaqueMediaPathResolver implements PublicAssetsPathResolverInterface
{
    public const int HASH_LENGTH = 16;
    private const string SECRET_SALT = 'meetagain-media-v1';

    public function __construct(
        private AssetMapperRepository $repository,
    ) {}

    public function resolvePublicPath(string $logicalPath): string
    {
        $ext = pathinfo($logicalPath, PATHINFO_EXTENSION);
        $stablePath = $logicalPath;
        $versionQuery = '';
        $looksDigested = preg_match('/^(.*)-([A-Za-z0-9_-]{7})(\.\w+)$/', $logicalPath, $matches) === 1;
        if ($looksDigested && $this->repository->find($logicalPath) === null) {
            $stablePath = $matches[1] . $matches[3];
            $versionQuery = '?v=' . $matches[2];
        }

        return '/media/' . $this->hashLogicalPath($stablePath) . '.' . $this->normalizeExtension($ext) . $versionQuery;
    }

    public function hashLogicalPath(string $logicalPath): string
    {
        return substr(hash('sha256', self::SECRET_SALT . '|' . $logicalPath), 0, self::HASH_LENGTH);
    }

    private function normalizeExtension(string $ext): string
    {
        return match ($ext) {
            'scss', 'sass' => 'css',
            'mjs' => 'js',
            '' => 'bin',
            default => $ext,
        };
    }
}
