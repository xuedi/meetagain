<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal;

use Module\Acknowledgement\Contract\Outcome;
use Module\Acknowledgement\Internal\Entity\Page;
use Module\Acknowledgement\Internal\Entity\Record;
use Module\Acknowledgement\Internal\Entity\Version;
use Module\Acknowledgement\Internal\Repository\RecordRepository;
use Module\Acknowledgement\Internal\Repository\VersionRepository;

final readonly class History
{
    public function __construct(
        private VersionRepository $versions,
        private RecordRepository $records,
        private Audience $audience,
    ) {}

    public function find(int $versionId): ?Version
    {
        return $this->versions->find($versionId);
    }

    /**
     * @return list<Version> newest first
     */
    public function of(Page $page): array
    {
        return $this->versions->findHistory($page);
    }

    public function numbered(Page $page, int $number): ?Version
    {
        return $this->versions->findNumber($page, $number);
    }

    public function newest(Page $page): ?Version
    {
        return $this->versions->findNewest($page);
    }

    public function newestAsking(Page $page): ?Version
    {
        return $this->versions->findNewestAsking($page);
    }

    /**
     * @return list<Record> oldest first
     */
    public function answers(Version $version, Outcome $outcome): array
    {
        $matching = [];
        foreach ($this->records->findForVersion($version) as $record) {
            if ($record->getOutcome() === $outcome) {
                $matching[] = $record;
            }
        }

        return $matching;
    }

    /**
     * @return array{acknowledged: int, declined: int, pending: int}
     */
    public function counts(Version $version): array
    {
        return [
            'acknowledged' => count($this->answers($version, Outcome::Acknowledged)),
            'declined' => count($this->answers($version, Outcome::Declined)),
            'pending' => count($this->audience->waiting($version)),
        ];
    }
}
