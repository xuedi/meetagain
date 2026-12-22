<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal;

use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Module\Acknowledgement\Contract\AcknowledgementsInterface;
use Module\Acknowledgement\Contract\Answer;
use Module\Acknowledgement\Contract\Outcome;
use Module\Acknowledgement\Contract\WaitingVersion;
use Module\Acknowledgement\Internal\Entity\Record;
use Module\Acknowledgement\Internal\Entity\Version;
use Module\Acknowledgement\Internal\Repository\PageRepository;
use Module\Acknowledgement\Internal\Repository\RecordRepository;
use Module\Acknowledgement\Internal\Repository\VersionRepository;
use Override;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class Answers implements AcknowledgementsInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private PageRepository $pages,
        private VersionRepository $versions,
        private RecordRepository $records,
        private Audience $audience,
        private Refusal $refusal,
        private ClockInterface $clock,
    ) {}

    #[Override]
    public function waitingFor(int $userId): array
    {
        $user = $this->em->find(User::class, $userId);
        if ($user === null) {
            return [];
        }

        $waiting = [];
        foreach ($this->waitingVersions($user) as $version) {
            $waiting[] = new WaitingVersion((int) $version->getId(), $version->getPage()->getCmsId(), $version->getNumber());
        }

        return $waiting;
    }

    #[Override]
    public function latestAnswer(int $userId, int $pageId): ?Answer
    {
        $page = $this->pages->findByCmsId($pageId);
        $record = $page === null ? null : $this->records->findForMember($page, $userId)[0] ?? null;
        if ($record === null) {
            return null;
        }

        return new Answer($pageId, $record->getVersion()->getNumber(), $record->getOutcome(), $record->getRecordedAt());
    }

    #[Override]
    public function forget(int $pageId): void
    {
        $page = $this->pages->findByCmsId($pageId);
        if ($page === null) {
            return;
        }

        $this->em->remove($page);
        $this->em->flush();
    }

    #[Override]
    public function watchedId(int $pageId): ?int
    {
        return $this->pages->findByCmsId($pageId)?->getId();
    }

    /**
     * @return list<Version>
     */
    public function waitingVersions(User $user): array
    {
        $asking = $this->versions->findAsking();
        if ($asking === []) {
            return [];
        }

        $acknowledged = $this->records->findAnsweredVersionIds((int) $user->getId(), Outcome::Acknowledged);
        $waiting = [];
        foreach ($asking as $version) {
            if ($user->getCreatedAt() >= $version->getApprovedAt() || in_array($version->getId(), $acknowledged, true)) {
                continue;
            }
            if ($this->audience->isWaitingOn($version, $user)) {
                $waiting[] = $version;
            }
        }

        return $waiting;
    }

    public function isAsked(Version $version, User $user): bool
    {
        if ($this->versions->findNewestAsking($version->getPage()) !== $version) {
            return false;
        }

        return $this->audience->isWaitingOn($version, $user);
    }

    public function find(Version $version, User $user): ?Record
    {
        return $this->records->findFor($version, (int) $user->getId());
    }

    /**
     * @return bool false when the member has answered already and nothing asks them again
     */
    public function answer(int $versionId, User $user, Outcome $outcome): bool
    {
        $version = $this->versions->find($versionId);
        if ($version === null) {
            throw new AccessDeniedException();
        }
        if (!$this->mayAnswer($version, $user, $outcome)) {
            if ($this->find($version, $user) === null) {
                throw new AccessDeniedException();
            }

            return false;
        }

        return $this->em->wrapInTransaction(function () use ($version, $user, $outcome): bool {
            $this->em->lock($version, LockMode::PESSIMISTIC_WRITE);
            if (!$this->mayAnswer($version, $user, $outcome)) {
                return false;
            }
            $this->record($version, $user, $outcome);

            return true;
        });
    }

    /**
     * @return Version|null the earlier version with another text the member answered last, else the newest such version
     */
    public function comparable(Version $version, User $user, string $locale): ?Version
    {
        $answered = $this->records->findAnsweredVersionIds((int) $user->getId());
        $newest = null;
        foreach ($this->versions->findBefore($version) as $earlier) {
            $checksum = $earlier->getLocaleChecksum($locale);
            if ($checksum === null || $checksum === $version->getLocaleChecksum($locale)) {
                continue;
            }
            if (in_array($earlier->getId(), $answered, true)) {
                return $earlier;
            }
            $newest ??= $earlier;
        }

        return $newest;
    }

    public function mayAnswer(Version $version, User $user, Outcome $outcome): bool
    {
        if ($this->isAsked($version, $user)) {
            return true;
        }

        return $outcome === Outcome::Acknowledged && $this->refusal->refused($user) === $version;
    }

    private function record(Version $version, User $user, Outcome $outcome): void
    {
        $locale = $version->localeFor($user->getLocale());
        $checksum = (string) $version->getLocaleChecksum($locale);
        $given = $this->find($version, $user);
        if ($given !== null) {
            $given->revise($outcome, $locale, $checksum, $this->clock->now());

            return;
        }

        $this->em->persist(new Record($version, (int) $user->getId(), $outcome, $locale, $checksum, $this->clock->now()));
    }
}
