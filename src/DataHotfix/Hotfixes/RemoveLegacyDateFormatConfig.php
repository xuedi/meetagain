<?php declare(strict_types=1);

namespace App\DataHotfix\Hotfixes;

use App\DataHotfix\DataHotfixInterface;
use App\Entity\Config;
use App\Repository\ConfigRepository;
use Doctrine\ORM\EntityManagerInterface;
use Override;

readonly class RemoveLegacyDateFormatConfig implements DataHotfixInterface
{
    public function __construct(
        private MoveDateFormatToSettings $moveDateFormat,
        private ConfigRepository $configRepository,
        private EntityManagerInterface $entityManager,
    ) {}

    #[Override]
    public function getIdentifier(): string
    {
        return '2026_12_11_remove_legacy_date_format_config';
    }

    #[Override]
    public function execute(): void
    {
        $this->moveDateFormat->execute();

        $legacy = $this->configRepository->findOneBy(['name' => MoveDateFormatToSettings::LEGACY_KEY]);
        if (!$legacy instanceof Config) {
            return;
        }

        $this->entityManager->remove($legacy);
        $this->entityManager->flush();
    }
}
