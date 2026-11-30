<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Entity\User;
use App\Service\Member\DirectoryCaptionProviderInterface;
use Override;
use Plugin\Association\Repository\MemberRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Twig\Environment;

final readonly class DirectoryCaption implements DirectoryCaptionProviderInterface
{
    public function __construct(
        private OrganizationService $organizations,
        private MemberRepository $members,
        private Security $security,
        private ClockInterface $clock,
        private Environment $twig,
    ) {}

    #[Override]
    public function getDirectoryCaptionHtml(): ?string
    {
        $organization = $this->organizations->currentWhereActive();
        if ($organization === null) {
            return null;
        }

        return $this->twig->render('@Association/membership/_directory_caption.html.twig', [
            'memberCount' => $this->members->countCurrent($organization, $this->clock->now()),
            'loggedIn' => $this->security->getUser() instanceof User,
        ]);
    }
}
