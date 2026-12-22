<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Module\Acknowledgement\Contract\AudienceFilterInterface;
use Module\Acknowledgement\Contract\MemberSourceInterface;
use Module\Acknowledgement\Contract\PageSourceInterface;
use Module\Acknowledgement\Internal\Entity\Page;
use Module\Acknowledgement\Internal\Entity\Version;
use Module\Acknowledgement\Internal\Repository\RecordRepository;
use Module\Acknowledgement\Internal\Repository\VersionRepository;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class Audience
{
    /**
     * @param iterable<AudienceFilterInterface> $filters
     */
    public function __construct(
        private EntityManagerInterface $em,
        private MemberSourceInterface $members,
        private PageSourceInterface $source,
        private VersionRepository $versions,
        private RecordRepository $records,
        #[AutowireIterator(AudienceFilterInterface::class)]
        private iterable $filters,
    ) {}

    /**
     * @param  list<int>|null $among
     * @return list<User> the members the version still waits on
     */
    public function waiting(Version $version, ?array $among = null): array
    {
        $userIds = $this->concerned($version, $among);
        if ($userIds === []) {
            return [];
        }

        $answers = [];
        foreach ($this->records->findAnswers($version->getPage(), $among) as $answer) {
            $answers[$answer['userId']][] = $answer;
        }
        $texts = $this->texts($version);
        $waiting = [];
        foreach ($this->em->getRepository(User::class)->findBy(['id' => $userIds], ['name' => 'ASC']) as $user) {
            $locale = $version->localeFor($user->getLocale());
            if ($texts->standing($version, $locale, $answers[(int) $user->getId()] ?? []) === Standing::Open) {
                $waiting[] = $user;
            }
        }

        return $waiting;
    }

    public function isWaitingOn(Version $version, User $user): bool
    {
        if ($this->standing($version, $user) !== Standing::Open) {
            return false;
        }

        return $this->concerned($version, [(int) $user->getId()]) !== [];
    }

    public function standing(Version $version, User $user): Standing
    {
        $answers = $this->records->findAnswers($version->getPage(), [(int) $user->getId()]);

        return $this->texts($version)->standing($version, $version->localeFor($user->getLocale()), $answers);
    }

    public function isMandatory(Version $version, string $locale): bool
    {
        return $this->texts($version)->isMandatory($version, $locale);
    }

    public function isEveryone(Page $page): bool
    {
        foreach ($this->filters as $filter) {
            if (!$filter->concernsEveryone($page->getCmsId())) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<int>|null $among
     * @return list<int>
     */
    private function concerned(Version $version, ?array $among): array
    {
        $pageId = $version->getPage()->getCmsId();
        if ($this->source->find($pageId)?->isPublished !== true) {
            return [];
        }

        $userIds = $this->members->activeIdsRegisteredBefore($version->getApprovedAt(), $among);
        foreach ($this->filters as $filter) {
            if ($userIds === []) {
                return [];
            }
            $userIds = $filter->filterAudience($pageId, $userIds, $version->getApprovedAt());
        }

        return $userIds;
    }

    private function texts(Version $version): TextHistory
    {
        return new TextHistory($this->versions->findHistory($version->getPage()));
    }
}
