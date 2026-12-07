<?php declare(strict_types=1);

namespace Plugin\Association\Assembly;

use App\Entity\User;
use Plugin\Association\Entity\AssemblyState;
use Plugin\Association\Service\AssemblyService;
use Plugin\Association\Service\ConvocationService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\OverviewService;
use Plugin\Association\Service\RegisterService;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Environment;

readonly class Tile
{
    public function __construct(
        private OrganizationService $organizations,
        private AssemblyService $assemblies,
        private ConvocationService $convocations,
        private RegisterService $register,
        private OverviewService $overview,
        private Security $security,
        private Environment $twig,
    ) {}

    public function render(int $eventId): ?string
    {
        $organization = $this->organizations->currentWhereActive();
        $assembly = $organization === null ? null : $this->assemblies->forEvent($organization, $eventId);
        if ($organization === null || $assembly === null) {
            return null;
        }

        $isBoard = $this->overview->isBoard();
        $state = $assembly->stateAt($this->assemblies->now());
        if ($state === AssemblyState::Draft && !$isBoard) {
            return null;
        }
        $user = $this->security->getUser();
        $member = $user instanceof User ? $this->register->linkedMember($organization, $user) : null;
        $isMember = $member !== null && !$member->isFormer($this->register->today());

        return $this->twig->render('@Association/assembly/event_tile.html.twig', [
            'assembly' => $assembly,
            'state' => $state,
            'detailed' => $isBoard || $isMember,
            'isBoard' => $isBoard,
            'eventMoved' => $this->convocations->eventMoved($assembly),
        ]);
    }
}
