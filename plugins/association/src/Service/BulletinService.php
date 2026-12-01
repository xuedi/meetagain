<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use App\Service\Security\ContentSanitizer;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\BulletinChanged;
use Plugin\Association\Entity\Bulletin;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\BulletinRepository;
use Symfony\Component\Clock\ClockInterface;

readonly class BulletinService
{
    public function __construct(
        private BulletinRepository $bulletins,
        private ContentSanitizer $sanitizer,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * @return list<Bulletin>
     */
    public function all(Organization $organization): array
    {
        return $this->bulletins->findForOrganization($organization);
    }

    public function find(Organization $organization, int $id): ?Bulletin
    {
        return $this->bulletins->findOneOfOrganization($organization, $id);
    }

    public function draft(Organization $organization, ?User $author): Bulletin
    {
        return new Bulletin($organization, $author, $this->clock->now());
    }

    public function latestMeetingReport(Organization $organization, DateTimeImmutable $today): ?Bulletin
    {
        return $this->bulletins->findLatestMeetingReport($organization, $today);
    }

    public function save(Bulletin $bulletin, ?User $actor): void
    {
        $change = $bulletin->getId() === null ? BulletinChanged::PUBLISHED : BulletinChanged::UPDATED;
        if (!$bulletin->isMeetingReport()) {
            $bulletin->setHeldOn(null);
        }
        $bulletin->setTitle(trim($this->sanitizer->toPlainText($bulletin->getTitle())));
        $bulletin->setBody(trim($this->sanitizer->basic($bulletin->getBody())));
        $this->entityManager->persist($bulletin);
        $this->entityManager->flush();
        $this->log($bulletin, $change, $actor);
    }

    public function delete(Bulletin $bulletin, ?User $actor): void
    {
        $this->log($bulletin, BulletinChanged::DELETED, $actor);
        $this->entityManager->remove($bulletin);
        $this->entityManager->flush();
    }

    private function log(Bulletin $bulletin, string $change, ?User $actor): void
    {
        $this->activity->log(BulletinChanged::TYPE, $actor, [
            'bulletin_id' => $bulletin->getId(),
            'change' => $change,
        ]);
    }
}
