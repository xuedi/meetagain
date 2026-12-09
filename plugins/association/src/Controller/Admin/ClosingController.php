<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\AdminTop;
use DateTimeImmutable;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\BooksService;
use Plugin\Association\Service\ClosingService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/books/closings')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class ClosingController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly ClosingService $closings,
        private readonly BooksService $books,
    ) {
        parent::__construct($translator, 'closings', $organizations);
    }

    #[Route('', name: 'app_admin_association_closings', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }
        $verified = $request->query->getBoolean('verify') ? $this->closings->verify($organization) : null;
        $info = [];
        $through = $organization->getBooksClosedThrough();
        if ($through !== null) {
            $info[] = $this->tagInfo('is-light', 'association_admin_closings.tag_closed_through', ['%date%' => $through->format('Y-m-d')]);
        }
        $lastMonthEnd = $this->books->today()->modify('first day of this month')->modify('-1 day');

        return $this->render('@Association/admin/closings/list.html.twig', [
            'active' => $this->active(),
            'closings' => array_reverse($this->closings->all($organization)),
            'verified' => $verified,
            'suggested' => $lastMonthEnd,
            'violations' => $this->closings->violations($organization, $lastMonthEnd),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info === [] ? [$this->heading($this->translator->trans('association_admin_closings.title'))] : $info),
        ]);
    }

    #[Route('/close', name: 'app_admin_association_closings_close', methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function close(Request $request): Response
    {
        $organization = $this->organization();
        $this->requireToken($request, 'association_closings_close');
        $through = DateTimeImmutable::createFromFormat('!Y-m-d', $request->request->getString('through'));
        $violations = $through === false
            ? [new TranslatableMessage('association_admin_closings.violation_date')]
            : $this->closings->violations($organization, $through);
        if ($violations === [] && $through !== false) {
            $this->closings->close($organization, $through, $this->actor());
            $this->addFlash('success', $this->translator->trans('association_admin_closings.flash_closed', ['%date%' => $through->format('Y-m-d')]));
        }
        $this->flashAll($violations);

        return $this->redirectToRoute('app_admin_association_closings');
    }
}
