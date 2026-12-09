<?php declare(strict_types=1);

namespace App\Comment;

/**
 * Opt-in beside TargetProviderInterface: lets an author send their own comment to the target's audience by email.
 */
interface SendableTargetInterface
{
    /** Whether the current visitor may send comments on this target. */
    public function canSend(int $targetId): bool;

    /** How many people a send by this author would reach now. */
    public function countRecipients(int $targetId, int $authorId): int;

    /** Sends the comment text to the audience and returns how many messages were queued. */
    public function send(int $targetId, int $authorId, string $content): int;

    /** Translated wording that names the audience on the send button, the confirm overlay and the sent marker. */
    public function sendWording(int $recipients): SendWording;
}
