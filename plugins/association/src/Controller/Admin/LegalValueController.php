<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\AdminTop;
use DateTimeImmutable;
use Plugin\Association\Jurisdiction\LegalUnit;
use Plugin\Association\Jurisdiction\Registry;
use Plugin\Association\Service\LegalValues;
use Plugin\Association\Service\OrganizationService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/legal-values')]
#[IsGranted('ROLE_ADMIN')]
final class LegalValueController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly LegalValues $legalValues,
        private readonly Registry $registry,
    ) {
        parent::__construct($translator, 'legal_values', $organizations);
    }

    #[Route('', name: 'app_admin_association_legal_values', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $jurisdictions = array_values($this->registry->choices());
        $jurisdiction = $request->query->getString('jurisdiction', $jurisdictions[0] ?? '');

        return $this->render('@Association/admin/legal_values/list.html.twig', [
            'active' => $this->active(),
            'jurisdictions' => $this->registry->choices(),
            'jurisdiction' => $jurisdiction,
            'values' => $this->legalValues->all($jurisdiction),
            'keys' => $this->legalValues->keys($jurisdiction),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [$this->heading($this->translator->trans('association_admin_legal_values.title'))]),
        ]);
    }

    #[Route('/add', name: 'app_admin_association_legal_values_add', methods: ['POST'])]
    public function add(Request $request): Response
    {
        $this->requireToken($request, 'association_legal_values_add');
        $jurisdiction = $request->request->getString('jurisdiction');
        $key = $request->request->getString('key');
        $validFrom = DateTimeImmutable::createFromFormat('!Y-m-d', $request->request->getString('valid_from'));
        $raw = trim(str_replace(',', '.', $request->request->getString('value')));
        $unit = $this->legalValues->keys($jurisdiction)[$key] ?? null;
        $value = is_numeric($raw) ? ($unit === LegalUnit::Money ? (int) round((float) $raw * 100) : (int) $raw) : -1;
        $violations = $validFrom === false
            ? [new TranslatableMessage('association_admin_legal_values.violation_date')]
            : $this->legalValues->additionViolations($jurisdiction, $key, $validFrom, $value);
        if ($violations === [] && $validFrom !== false) {
            $this->legalValues->add($jurisdiction, $key, $validFrom, $value, $request->request->getString('note') ?: null, $this->actor());
        }
        $this->flashAll($violations);

        return $this->redirectToRoute('app_admin_association_legal_values', ['jurisdiction' => $jurisdiction]);
    }
}
