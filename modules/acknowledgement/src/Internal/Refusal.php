<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal;

use App\Entity\User;
use App\Enum\UserRole;
use App\Service\Member\Restriction;
use App\Service\Member\RestrictionProviderInterface;
use Module\Acknowledgement\Contract\PageSourceInterface;
use Module\Acknowledgement\Internal\Entity\Version;
use Module\Acknowledgement\Internal\Repository\PageRepository;
use Module\Acknowledgement\Internal\Repository\RecordRepository;
use Module\Acknowledgement\Internal\Repository\VersionRepository;
use Override;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class Refusal implements RestrictionProviderInterface
{
    public function __construct(
        private PageRepository $pages,
        private VersionRepository $versions,
        private RecordRepository $records,
        private Audience $audience,
        private PageSourceInterface $source,
        private Watchlist $watchlist,
        private UrlGeneratorInterface $urlGenerator,
    ) {}

    #[Override]
    public function getRestrictions(User $user): array
    {
        $version = $this->refused($user);
        if ($version === null) {
            return [];
        }

        return [
            new Restriction(
                id: 'page-version-' . $version->getId(),
                labelKey: 'review_page_version.restriction_source',
                isInForce: true,
                labelParams: ['%page%' => $this->watchlist->versionTitle($version, $version->localeFor($user->getLocale()))],
                since: $this->records->findFor($version, (int) $user->getId())?->getRecordedAt(),
                resolveUrl: $this->urlGenerator->generate('app_review_page_version', ['id' => $version->getId()]),
                resolveLabelKey: 'review_page_version.restriction_resolve',
            ),
        ];
    }

    public function wouldRestrict(Version $version, User $user): bool
    {
        if (!$this->audience->isMandatory($version, $version->localeFor($user->getLocale()))) {
            return false;
        }

        return $this->audience->isEveryone($version->getPage()) && $user->getRole() !== UserRole::Admin;
    }

    /**
     * @return Version|null the mandatory version the member declined and has to accept to write again
     */
    public function refused(User $user): ?Version
    {
        foreach ($this->pages->findMandatoryDeclinedBy((int) $user->getId()) as $page) {
            $version = $this->versions->findNewestAsking($page);
            if ($version === null || $this->audience->standing($version, $user) !== Standing::Refused) {
                continue;
            }
            if ($this->source->find($page->getCmsId())?->isPublished === true && $this->audience->isEveryone($page)) {
                return $version;
            }
        }

        return null;
    }
}
