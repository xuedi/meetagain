<?php declare(strict_types=1);

namespace Module\Acknowledgement\Contract;

/**
 * What a member has answered and what still waits on them.
 */
interface AcknowledgementsInterface
{
    /**
     * @return list<WaitingVersion>
     */
    public function waitingFor(int $userId): array;

    /**
     * The member's answer to the newest version of the page they answered, or null when they never did.
     */
    public function latestAnswer(int $userId, int $pageId): ?Answer;

    /**
     * Stops watching the page and deletes its versions with every answer to them, for content that must not outlive it.
     */
    public function forget(int $pageId): void;

    /**
     * The id the admin route `app_admin_page_version_show` takes, or null when the page is not watched.
     */
    public function watchedId(int $pageId): ?int;
}
