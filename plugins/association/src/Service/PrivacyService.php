<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Entity\User;
use App\Service\Config\LanguageService;
use App\Service\Security\ContentSanitizer;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\PrivacyNotice;
use Plugin\Association\Privacy\Activity;
use Plugin\Association\Privacy\ActivityInterface;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Repository\PrivacyNoticeRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Twig\Environment;

readonly class PrivacyService
{
    public const string NOTICE_TEMPLATE = '@Association/privacy/notice.html.twig';

    /**
     * @param iterable<ActivityInterface> $activities
     */
    public function __construct(
        #[AutowireIterator(ActivityInterface::class)]
        private iterable $activities,
        private PrivacyNoticeRepository $notices,
        private MemberRepository $members,
        private RegisterService $register,
        private LanguageService $languages,
        private ContentSanitizer $sanitizer,
        private Environment $twig,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * @return list<Activity>
     */
    public function activities(): array
    {
        $activities = [];
        foreach ($this->activities as $activity) {
            $activities[] = $activity->activity();
        }

        return $activities;
    }

    /**
     * @return list<string>
     */
    public function locales(): array
    {
        return $this->languages->getFilteredEnabledCodes();
    }

    public function latest(Organization $organization): ?PrivacyNotice
    {
        return $this->notices->findLatest($organization);
    }

    public function find(Organization $organization, int $version): ?PrivacyNotice
    {
        return $this->notices->findOneByVersion($organization, $version);
    }

    /**
     * @return list<PrivacyNotice>
     */
    public function versions(Organization $organization): array
    {
        return $this->notices->findForOrganization($organization);
    }

    public function noticeOn(Organization $organization, DateTimeImmutable $date): ?PrivacyNotice
    {
        $day = $date->format('Y-m-d');
        $current = null;
        foreach ($this->versions($organization) as $version) {
            if ($version->getPublishedOn()->format('Y-m-d') > $day) {
                continue;
            }
            $isLater =
                $current === null
                || [$version->getPublishedOn()->format('Y-m-d'), $version->getVersion()] > [
                    $current->getPublishedOn()->format('Y-m-d'),
                    $current->getVersion(),
                ];
            if ($isLater) {
                $current = $version;
            }
        }

        return $current;
    }

    public function noticeGivenTo(Member $member): ?PrivacyNotice
    {
        $givenOn = $member->getPrivacyNoticeGivenOn();

        return $givenOn === null ? null : $this->noticeOn($member->getOrganization(), $givenOn);
    }

    public function countWithoutNotice(Organization $organization): int
    {
        return $this->members->countCurrentWithoutNotice($organization, $this->register->today());
    }

    public function saveSettings(Organization $organization): void
    {
        $organization->setPrivacyContact($this->text($organization->getPrivacyContact()));
        $organization->setDataProtectionOfficer($this->text($organization->getDataProtectionOfficer()));
        $organization->setRecipients($this->text($organization->getRecipients()));
        $organization->setTechnicalMeasures($this->text($organization->getTechnicalMeasures()));
        $this->entityManager->flush();
    }

    public function saveAddendum(Organization $organization, ?string $addendum): void
    {
        $addendum = trim($this->sanitizer->basic((string) $addendum));
        $organization->setNoticeAddendum($addendum === '' ? null : $addendum);
        $this->entityManager->flush();
    }

    public function render(Organization $organization, string $locale): string
    {
        return trim($this->twig->render(self::NOTICE_TEMPLATE, [
            'organization' => $organization,
            'activities' => $this->activities(),
            'retentionYears' => $this->register->retentionYears($organization),
            'addendum' => $this->sanitizer->basic((string) $organization->getNoticeAddendum()),
            'locale' => $locale,
        ]));
    }

    public function publish(Organization $organization, string $locale, ?User $actor): PrivacyNotice
    {
        $notice = new PrivacyNotice(
            $organization,
            $this->notices->highestVersion($organization) + 1,
            $locale,
            $this->render($organization, $locale),
            $this->register->today(),
            (string) $actor?->getName(),
            $this->clock->now(),
        );
        $this->entityManager->persist($notice);
        $this->entityManager->flush();

        return $notice;
    }

    private function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
