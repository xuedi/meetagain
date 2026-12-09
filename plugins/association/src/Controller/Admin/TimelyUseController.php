<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\AdminTop;
use DateTimeImmutable;
use Plugin\Association\Entity\Reserve;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\BooksService;
use Plugin\Association\Service\ChartService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\TimelyUseService;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/books/timely-use')]
#[IsGranted(RegisterChecker::FINANCE_READ_ATTRIBUTE)]
final class TimelyUseController extends AbstractFinanceController implements AdminNavigationInterface, AdminTabsInterface
{
    public function __construct(
        TranslatorInterface $translator,
        OrganizationService $organizations,
        private readonly TimelyUseService $timelyUse,
        private readonly BooksService $books,
        private readonly ChartService $chart,
    ) {
        parent::__construct($translator, 'timely_use', $organizations);
    }

    #[Route('', name: 'app_admin_association_timely_use', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $request->query->getString('day')) ?: $this->books->today();
        $year = $this->chart->fiscalYear($organization, $day);
        $reserves = [];
        foreach ($this->timelyUse->reserves($organization) as $reserve) {
            $reserves[] = ['reserve' => $reserve, 'balance' => $this->timelyUse->balanceOf($reserve), 'movements' => $this->timelyUse->movementsOf($reserve)];
        }

        return $this->render('@Association/admin/timely_use/list.html.twig', [
            'active' => $this->active(),
            'rules' => $this->timelyUse->rules($organization),
            'year' => $year,
            'previousDay' => $year->previous()->start,
            'nextDay' => $year->end->modify('+1 day'),
            'account' => $this->timelyUse->account($organization, $year),
            'reserves' => $reserves,
            'freeLimit' => $this->timelyUse->freeReserveLimit($organization, $year),
            'freeAllocated' => $this->timelyUse->freeReserveAllocated($organization, $year),
            'resolutions' => $this->timelyUse->resolutionChoices($organization),
            'currency' => $organization->getCurrency(),
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: [$this->heading($this->translator->trans('association_admin_timely_use.title_year', [
                '%year%' => $year->label(),
            ]))]),
        ]);
    }

    #[Route('/reserves/new', name: 'app_admin_association_timely_use_reserve_new', methods: ['GET', 'POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function newReserve(Request $request): Response
    {
        $organization = $this->organization();
        $reserve = $this->timelyUse->draftReserve($organization);
        $kinds = [];
        foreach ($this->timelyUse->rules($organization)?->reserveKinds ?? [] as $kind) {
            $kinds[$this->translator->trans('association_admin_timely_use.reserve_kind_' . $kind)] = $kind;
        }
        $form = $this
            ->createFormBuilder($reserve, ['data_class' => Reserve::class])
            ->add('kind', ChoiceType::class, ['label' => 'association_admin_timely_use.field_kind', 'choices' => $kinds])
            ->add('name', TextType::class, ['label' => 'association_admin_timely_use.field_name', 'constraints' => [new NotBlank(), new Length(max: 191)]])
            ->add('purpose', TextareaType::class, ['label' => 'association_admin_timely_use.field_purpose', 'required' => false])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->timelyUse->saveReserve($reserve);

            return $this->redirectToRoute('app_admin_association_timely_use');
        }

        return $this->render('@Association/admin/books/form.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->formTop('association_admin_timely_use.title_new_reserve', $this->back('app_admin_association_timely_use')),
        ]);
    }

    #[Route('/reserves/{id}/move', name: 'app_admin_association_timely_use_move', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(RegisterChecker::FINANCE_ATTRIBUTE)]
    public function move(Request $request, int $id): Response
    {
        $organization = $this->organization();
        $reserve = $this->timelyUse->findReserve($organization, $id);
        if ($reserve === null) {
            throw $this->createNotFoundException('Reserve not found in the current association.');
        }
        $this->requireToken($request, 'association_timely_use_move' . $id);
        $value = trim(str_replace(',', '.', $request->request->getString('amount')));
        $amount = is_numeric($value) ? (int) round((float) $value * 100) : 0;
        if ($request->request->getString('direction') === 'release') {
            $amount = -abs($amount);
        }
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $request->request->getString('day')) ?: $this->books->today();
        $resolutionId = $request->request->getInt('resolution');
        $resolution = $resolutionId === 0 ? null : $this->timelyUse->findResolution($organization, $resolutionId);
        $violations = $this->timelyUse->movementViolations($reserve, $amount);
        if ($violations === []) {
            $this->timelyUse->move(
                $reserve,
                $this->chart->fiscalYear($organization, $day),
                $amount,
                $resolution,
                $request->request->getString('note') ?: null,
                $this->actor(),
            );
        }
        $this->flashAll($violations);

        return $this->redirectToRoute('app_admin_association_timely_use', ['day' => $day->format('Y-m-d')]);
    }
}
