<?php declare(strict_types=1);

namespace App\Portability;

use App\Entity\Image;

/**
 * Writes an image into the archive being assembled and returns the archive-relative path to store
 * alongside the exported row, or null when the image file is missing. addFile() carries any other
 * file a section keeps outside the database, stored under files/ with the name the section chose.
 */
interface ImageWriterInterface
{
    public function addImage(Image $image): ?string;

    public function addFile(string $name, string $contents): string;
}
