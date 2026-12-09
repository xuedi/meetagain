<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\BooksChanged;
use Plugin\Association\Books\ExporterInterface;
use Plugin\Association\Books\ExportFile;
use Plugin\Association\Entity\BooksExport;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\BooksExportRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Translation\TranslatableMessage;

readonly class BooksExportService
{
    /**
     * @param iterable<ExporterInterface> $exporters
     */
    public function __construct(
        #[AutowireIterator(ExporterInterface::class)]
        private iterable $exporters,
        private BooksService $books,
        private BooksExportRepository $log,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * @return array<string, ExporterInterface>
     */
    public function exporters(): array
    {
        $exporters = [];
        foreach ($this->exporters as $exporter) {
            $exporters[$exporter->getKey()] = $exporter;
        }

        return $exporters;
    }

    public function exporter(string $key): ?ExporterInterface
    {
        return $this->exporters()[$key] ?? null;
    }

    /**
     * @return list<BooksExport>
     */
    public function log(Organization $organization): array
    {
        return $this->log->findForOrganization($organization);
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function refusals(Organization $organization, ExporterInterface $exporter, DateTimeImmutable $from, DateTimeImmutable $through): array
    {
        if ($from > $through) {
            return [new TranslatableMessage('association_admin_reports.violation_range')];
        }

        return $exporter->refusals($organization, $from, $through, $this->books->list($organization, $from, $through));
    }

    public function export(
        Organization $organization,
        ExporterInterface $exporter,
        DateTimeImmutable $from,
        DateTimeImmutable $through,
        ?User $actor,
    ): ExportFile {
        $bookings = $this->books->list($organization, $from, $through);
        $fixed = $organization->isBooksClosedOn($through);
        $file = $exporter->export($organization, $from, $through, $bookings, $fixed);
        $entry = new BooksExport(
            $organization,
            $exporter->getKey(),
            $from,
            $through,
            $fixed,
            count($bookings),
            (string) $actor?->getName(),
            $this->clock->now(),
        );
        $this->entityManager->persist($entry);
        $this->entityManager->flush();
        $this->activity->log(BooksChanged::TYPE, $actor, ['change' => BooksChanged::EXPORTED, 'id' => (int) $entry->getId(), 'count' => count($bookings)]);

        return $file;
    }
}
