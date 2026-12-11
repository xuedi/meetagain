<?php declare(strict_types=1);

namespace App\Comment;

/**
 * Opt-in beside TargetProviderInterface: lets members attach files to their comments on this target.
 */
interface AttachableTargetInterface
{
    /** Whether the current visitor may read this target's comments and download their files. */
    public function canRead(int $targetId): bool;

    /** Whether a comment that carries at least one file may go without text. */
    public function isTextOptional(): bool;
}
