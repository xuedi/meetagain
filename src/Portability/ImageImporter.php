<?php declare(strict_types=1);

namespace App\Portability;

use App\Entity\Image;
use App\Entity\User;
use App\Enum\ImageType;
use App\ExtendedFilesystem;
use App\Service\Media\MetadataStripper;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use finfo;
use League\Flysystem\FilesystemOperator;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Target;

readonly class ImageImporter
{
    private const string NAME_PATTERN = '/^[0-9a-f]{40}$/';

    public function __construct(
        private EntityManagerInterface $em,
        private ExtendedFilesystem $fs,
        #[Target('imageStorage')]
        private FilesystemOperator $imageStorage,
        private MetadataStripper $metadataStripper,
        private LoggerInterface $logger,
    ) {}

    public function import(
        string $imagePath,
        ImageType $type,
        User $uploader,
        ?string $attribution = null,
        bool $attributionNotRequired = false,
        bool $store = true,
    ): ?Image {
        if (!$this->fs->fileExists($imagePath)) {
            return null;
        }

        $content = (string) $this->fs->getFileContents($imagePath);
        $extension = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));
        if ($extension === '') {
            return null;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->buffer($content) ?: 'application/octet-stream';

        $image = new Image();
        $archivedName = $this->archivedName($imagePath);
        if ($archivedName !== null && !$this->isNameTaken($archivedName)) {
            $image->setHash($archivedName);
        }

        if ($store) {
            try {
                $content = $this->metadataStripper->strip($content);
            } catch (RuntimeException $e) {
                $this->logger->warning('Skipped an archived image that cannot be read: {path}: {message}', [
                    'path' => basename($imagePath),
                    'message' => $e->getMessage(),
                ]);

                return null;
            }
            $this->imageStorage->write($image->getHash() . '.' . $extension, $content);
        }

        $image->setExtension($extension);
        $image->setMimeType($mimeType);
        $image->setSize(strlen($content));
        $image->setType($type);
        $image->setUploader($uploader);
        $image->setAttribution($attribution);
        $image->setAttributionNotRequired($attributionNotRequired);
        $image->setCreatedAt(new DateTimeImmutable());

        $this->em->persist($image);

        return $image;
    }

    public function archivedName(string $imagePath): ?string
    {
        $stem = strtolower(pathinfo($imagePath, PATHINFO_FILENAME));

        return preg_match(self::NAME_PATTERN, $stem) === 1 ? $stem : null;
    }

    private function isNameTaken(string $name): bool
    {
        foreach ($this->em->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof Image && $entity->getHash() === $name) {
                return true;
            }
        }

        return $this->em->getRepository(Image::class)->findOneBy(['hash' => $name]) !== null;
    }
}
