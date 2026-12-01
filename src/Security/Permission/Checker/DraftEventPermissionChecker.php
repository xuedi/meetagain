<?php declare(strict_types=1);

namespace App\Security\Permission\Checker;

use App\Entity\Event;
use App\Enum\EventStatus;
use App\Filter\Admin\Event\AdminEventListFilterService;
use App\Security\Permission\Attribute\PermissionAttribute as Attr;
use App\Security\Permission\CheckerInterface;
use App\Security\Permission\Context;
use Override;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class DraftEventPermissionChecker implements CheckerInterface
{
    public function __construct(
        private Security $security,
        private AdminEventListFilterService $adminEventFilter,
    ) {}

    #[Override]
    public function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === Attr::EVENT_VIEW && ($subject === null || $subject instanceof Event);
    }

    #[Override]
    public function vote(string $attribute, Context $context): ?bool
    {
        $event = $context->subject;
        if (!$event instanceof Event) {
            return null;
        }

        if ($event->getStatus() !== EventStatus::Draft) {
            return true;
        }

        return $this->security->isGranted(Attr::EVENT_UPDATE, $event) && $this->adminEventFilter->isEventAccessible((int) $event->getId());
    }
}
