<?php declare(strict_types=1);

namespace App\Anonymization\Anonymizer;

use App\Anonymization\AnonymizerInterface;
use App\Anonymization\Claim;
use App\Anonymization\Context;
use App\Comment\AttachmentService;
use App\Comment\Encryption\InstallKeyProvider;
use App\Repository\CommentAttachmentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Override;

readonly class AttachmentsAnonymizer implements AnonymizerInterface
{
    private const int BATCH = 100;

    public function __construct(
        private CommentAttachmentRepository $repository,
        private AttachmentService $attachments,
        private InstallKeyProvider $installKey,
        private EntityManagerInterface $em,
    ) {}

    #[Override]
    public function getOrder(): int
    {
        return 91;
    }

    #[Override]
    public function getClaims(): array
    {
        return [
            Claim::columns('comment_attachment', rewritten: ['original_name', 'mime_type', 'key_id', 'storage_key', 'thumbnail_key', 'display_key']),
        ];
    }

    #[Override]
    public function anonymize(Context $context): void
    {
        $this->installKey->forget();

        $count = 0;
        $afterId = null;
        do {
            $batch = $this->repository->findAfterId($afterId, self::BATCH);
            if ($batch === []) {
                break;
            }
            foreach ($batch as $attachment) {
                $this->attachments->replaceWithPlaceholder($attachment);
                $afterId = (int) $attachment->getId();
                $count++;
            }
            $this->em->flush();
            $this->em->clear();
            $context->report(sprintf('comment attachments replaced: %d', $count));
        } while (count($batch) === self::BATCH);
    }
}
