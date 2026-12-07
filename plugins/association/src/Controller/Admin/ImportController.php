<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Navigation\AdminNavigationInterface;
use App\Admin\Tabs\AdminTabsInterface;
use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\Actions\AdminTopActionForm;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Entity\User;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\RegisterImport;
use Plugin\Association\Import\Field;
use Plugin\Association\Import\RejectedException;
use Plugin\Association\Import\Report;
use Plugin\Association\Import\Stash;
use Plugin\Association\Import\Table;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\ImportService;
use Plugin\Association\Service\MembershipTypeService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/association/register/import')]
#[IsGranted(RegisterChecker::ATTRIBUTE)]
final class ImportController extends AbstractTabController implements AdminNavigationInterface, AdminTabsInterface
{
    public const int SAMPLE_VALUES = 3;
    public const int PREVIEW_NOTED = 50;
    private const string ID = '[a-f0-9]{32}';
    private const string KEY = 'association_admin_import.';

    public function __construct(
        TranslatorInterface $translator,
        private readonly OrganizationService $organizations,
        private readonly ImportService $imports,
        private readonly MembershipTypeService $types,
    ) {
        parent::__construct($translator, 'register');
    }

    #[Route('', name: 'app_admin_association_import', methods: ['GET', 'POST'])]
    public function upload(Request $request): Response
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            return $this->redirectToRoute('app_admin_association_organization');
        }

        $form = $this
            ->createFormBuilder()
            ->add('file', FileType::class, [
                'label' => self::KEY . 'field_file',
                'help' => self::KEY . 'help_file',
                'constraints' => [new NotNull()],
            ])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile $file */
            $file = $form->get('file')->getData();
            try {
                if ($file->getSize() > ImportService::MAX_BYTES) {
                    throw new RejectedException(self::KEY . 'error_too_large', ['%max%' => intdiv(ImportService::MAX_BYTES, 1_048_576)]);
                }
                $stash = $this->imports->upload($organization, $this->user(), $file->getClientOriginalName(), $file->getContent());

                return $this->redirectToRoute('app_admin_association_import_columns', ['id' => $stash->id]);
            } catch (RejectedException $exception) {
                $form->addError(new FormError($this->translator->trans($exception->getMessage(), $exception->parameters)));
            }
        }

        $title = htmlspecialchars($this->translator->trans(self::KEY . 'page_title'));
        $info = [new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $title))];
        $response = new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);

        return $this->render(
            '@Association/admin/import/upload.html.twig',
            [
                'active' => $this->active(),
                'form' => $form,
                'maxRows' => Table::MAX_ROWS,
                'imports' => $this->imports->logOf($organization),
                'adminTabs' => $this->getTabs(),
                'adminTop' => new AdminTop(info: $info, actions: [$this->back('app_admin_association_register')]),
            ],
            $response,
        );
    }

    #[Route('/{id}/columns', name: 'app_admin_association_import_columns', requirements: ['id' => self::ID], methods: ['GET', 'POST'])]
    public function columns(Request $request, string $id): Response
    {
        [$organization, $stash] = $this->stash($id);
        $table = $this->imports->table($stash);
        $data = ['include_former' => $stash->includeFormer];
        $builder = $this->createFormBuilder($data);
        foreach ($table->header as $index => $header) {
            $builder->add('column_' . $index, EnumType::class, [
                'class' => Field::class,
                'choice_label' => static fn(Field $field): string => $field->label(),
                'label' => $header === '' ? '-' : $header,
                'translation_domain' => false,
                'choice_translation_domain' => 'messages',
                'data' => $stash->mapping[$index] ?? Field::Ignore,
            ]);
        }
        $builder->add('include_former', CheckboxType::class, [
            'label' => self::KEY . 'field_include_former',
            'help' => self::KEY . 'help_include_former',
            'required' => false,
        ]);
        $form = $builder->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $mapping = $this->mapping($form, count($table->header));
            if ($mapping !== null) {
                $stash = $this->imports->saveMapping($organization, $stash, $mapping, (bool) $form->get('include_former')->getData());

                return $this->redirectToRoute($stash->types === [] ? 'app_admin_association_import_preview' : 'app_admin_association_import_types', [
                    'id' => $stash->id,
                ]);
            }
        }

        $response = new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);

        return $this->render(
            '@Association/admin/import/columns.html.twig',
            [
                'active' => $this->active(),
                'form' => $form,
                'header' => $table->header,
                'samples' => $this->samples($table),
                'rowCount' => count($table->rows),
                'adminTabs' => $this->getTabs(),
                'adminTop' => $this->top($stash, 'app_admin_association_import'),
            ],
            $response,
        );
    }

    #[Route('/{id}/types', name: 'app_admin_association_import_types', requirements: ['id' => self::ID], methods: ['GET', 'POST'])]
    public function types(Request $request, string $id): Response
    {
        [$organization, $stash] = $this->stash($id);
        $values = $this->imports->typeValues($stash, $this->imports->table($stash));
        $choices = [];
        foreach ($this->types->choosable($organization, null) as $type) {
            $choices[$type->getName()] = (string) $type->getId();
        }

        $builder = $this->createFormBuilder();
        $index = 0;
        foreach ($values as $value => $count) {
            $value = (string) $value;
            $builder->add('type_' . $index++, ChoiceType::class, [
                'label' => sprintf('%s (%d)', $value, $count),
                'translation_domain' => false,
                'choices' => [
                    $this->translator->trans(self::KEY . 'type_new', ['%name%' => $value]) => Stash::TYPE_NEW,
                    $this->translator->trans(self::KEY . 'type_none') => Stash::TYPE_NONE,
                    ...$choices,
                ],
                'data' => $stash->types[$value] ?? Stash::TYPE_NEW,
            ]);
        }
        $form = $builder->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $types = [];
            $index = 0;
            foreach (array_keys($values) as $value) {
                $types[(string) $value] = (string) $form->get('type_' . $index++)->getData();
            }
            $this->imports->saveTypes($stash, $types);

            return $this->redirectToRoute('app_admin_association_import_preview', ['id' => $stash->id]);
        }

        return $this->render('@Association/admin/import/types.html.twig', [
            'active' => $this->active(),
            'form' => $form,
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top($stash, 'app_admin_association_import_columns'),
        ]);
    }

    #[Route('/{id}/preview', name: 'app_admin_association_import_preview', requirements: ['id' => self::ID], methods: ['GET'])]
    public function preview(string $id): Response
    {
        [$organization, $stash] = $this->stash($id);
        $report = $this->imports->check($organization, $stash);

        return $this->render('@Association/admin/import/preview.html.twig', [
            'active' => $this->active(),
            'report' => $report,
            'noted' => array_slice($report->noted(), 0, self::PREVIEW_NOTED),
            'typesCreated' => $this->typesCreated($stash, $report),
            'adminTabs' => $this->getTabs(),
            'adminTop' => $this->top(
                $stash,
                $stash->types === [] ? 'app_admin_association_import_columns' : 'app_admin_association_import_types',
                count($report->valid()),
            ),
        ]);
    }

    #[Route('/{id}/commit', name: 'app_admin_association_import_commit', requirements: ['id' => self::ID], methods: ['POST'])]
    public function commit(Request $request, string $id): Response
    {
        [$organization, $stash] = $this->stash($id);
        if (!$this->isCsrfTokenValid('association_import_commit' . $stash->id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $batch = $this->imports->commit($organization, $stash, $this->user());
        if ($batch === null) {
            $this->addFlash('warning', self::KEY . 'flash_nothing_to_import');

            return $this->redirectToRoute('app_admin_association_import_preview', ['id' => $stash->id]);
        }

        return $this->redirectToRoute('app_admin_association_import_show', ['batch' => $batch->getId()]);
    }

    #[Route('/batch/{batch}', name: 'app_admin_association_import_show', requirements: ['batch' => '\d+'], methods: ['GET'])]
    public function show(int $batch): Response
    {
        $import = $this->batch($batch);
        $undoneAt = $import->getUndoneAt();
        $state = $undoneAt === null
            ? sprintf('<span class="tag is-success is-medium">%s</span>', htmlspecialchars($this->translator->trans(self::KEY . 'state_imported')))
            : sprintf(
                '<span class="tag is-light is-medium">%s</span>',
                htmlspecialchars($this->translator->trans(self::KEY . 'state_undone', [
                    '%date%' => $undoneAt->format('Y-m-d H:i'),
                ])),
            );
        $refusal = $undoneAt === null ? $this->imports->undoRefusal($import) : null;
        $actions = [];
        if ($undoneAt === null && $refusal === null) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans(self::KEY . 'button_undo'),
                target: $this->generateUrl('app_admin_association_import_undo', ['batch' => $import->getId()]),
                csrfTokenId: 'association_import_undo' . $import->getId(),
                icon: 'rotate-left',
                variant: 'is-danger',
                confirm: $this->translator->trans(self::KEY . 'confirm_undo', ['%count%' => $import->getCreatedCount()]),
            );
        }
        $actions[] = $this->back('app_admin_association_import');

        $fileName = htmlspecialchars($import->getFileName());
        $info = [
            new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $fileName)),
            new AdminTopInfoHtml($state),
        ];

        return $this->render('@Association/admin/import/show.html.twig', [
            'active' => $this->active(),
            'import' => $import,
            'refusal' => $refusal,
            'adminTabs' => $this->getTabs(),
            'adminTop' => new AdminTop(info: $info, actions: $actions),
        ]);
    }

    #[Route('/batch/{batch}/undo', name: 'app_admin_association_import_undo', requirements: ['batch' => '\d+'], methods: ['POST'])]
    public function undo(Request $request, int $batch): Response
    {
        $import = $this->batch($batch);
        if (!$this->isCsrfTokenValid('association_import_undo' . $import->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $refusal = $this->imports->undo($import, $this->user());
        if ($refusal !== null) {
            $this->addFlash('error', $refusal->trans($this->translator));
        }

        return $this->redirectToRoute('app_admin_association_import_show', ['batch' => $import->getId()]);
    }

    #[Route('/{id}/cancel', name: 'app_admin_association_import_cancel', requirements: ['id' => self::ID], methods: ['POST'])]
    public function cancel(Request $request, string $id): Response
    {
        [, $stash] = $this->stash($id);
        if (!$this->isCsrfTokenValid('association_import_cancel' . $stash->id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $this->imports->discard($stash);

        return $this->redirectToRoute('app_admin_association_register');
    }

    /**
     * @return array{Organization, Stash}
     */
    private function stash(string $id): array
    {
        $organization = $this->organizations->current();
        $stash = $organization === null ? null : $this->imports->load($organization, $this->user(), $id);
        if ($organization === null || $stash === null) {
            throw $this->createNotFoundException('Import not found for the current association and user.');
        }

        return [$organization, $stash];
    }

    private function batch(int $id): RegisterImport
    {
        $organization = $this->organizations->current();
        $import = $organization === null ? null : $this->imports->find($organization, $id);
        if ($import === null) {
            throw $this->createNotFoundException('Import not found in the current association.');
        }

        return $import;
    }

    private function user(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    /**
     * @return ?list<Field>
     */
    private function mapping(FormInterface $form, int $columns): ?array
    {
        $mapping = [];
        $taken = [];
        $valid = true;
        for ($index = 0; $index < $columns; ++$index) {
            $field = $form->get('column_' . $index)->getData();
            $field = $field instanceof Field ? $field : Field::Ignore;
            if ($field !== Field::Ignore && isset($taken[$field->value])) {
                $form->get('column_' . $index)->addError(new FormError($this->translator->trans(self::KEY . 'error_field_twice', [
                    '%field%' => $this->translator->trans($field->label()),
                ])));
                $valid = false;
            }
            $taken[$field->value] = true;
            $mapping[] = $field;
        }

        $hasName = isset($taken[Field::LastName->value]) || isset($taken[Field::FullName->value]);
        if (!$hasName || !isset($taken[Field::JoinedOn->value])) {
            $form->addError(new FormError($this->translator->trans(self::KEY . 'error_required_fields')));
            $valid = false;
        }

        return $valid ? $mapping : null;
    }

    /**
     * @return list<list<string>>
     */
    private function samples(Table $table): array
    {
        $samples = [];
        foreach (array_keys($table->header) as $index) {
            $values = [];
            foreach ($table->rows as $row) {
                $cell = $row[$index];
                $value = is_string($cell) ? $cell : $cell->format('d.m.Y');
                if ($value !== '' && !in_array($value, $values, true)) {
                    $values[] = $value;
                }
                if (count($values) >= self::SAMPLE_VALUES) {
                    break;
                }
            }
            $samples[] = $values;
        }

        return $samples;
    }

    private function typesCreated(Stash $stash, Report $report): int
    {
        $created = [];
        foreach ($report->valid() as $candidate) {
            if (($stash->types[$candidate->typeValue] ?? null) === Stash::TYPE_NEW) {
                $created[$candidate->typeValue] = true;
            }
        }

        return count($created);
    }

    private function top(Stash $stash, string $backRoute, int $importable = 0): AdminTop
    {
        $actions = [];
        if ($importable > 0) {
            $actions[] = new AdminTopActionForm(
                label: $this->translator->trans(self::KEY . 'button_commit', ['%count%' => $importable]),
                target: $this->generateUrl('app_admin_association_import_commit', ['id' => $stash->id]),
                csrfTokenId: 'association_import_commit' . $stash->id,
                icon: 'file-import',
            );
        }

        $fileName = htmlspecialchars($stash->fileName);
        $profile = htmlspecialchars($this->translator->trans(self::KEY . 'profile_' . $stash->profileKey));

        return new AdminTop(info: [
            new AdminTopInfoHtml(sprintf('<strong>%s</strong>', $fileName)),
            new AdminTopInfoHtml(sprintf('<span class="tag is-light is-medium">%s</span>', $profile)),
        ], actions: [
            ...$actions,
            new AdminTopActionForm(
                label: $this->translator->trans(self::KEY . 'button_cancel'),
                target: $this->generateUrl('app_admin_association_import_cancel', ['id' => $stash->id]),
                csrfTokenId: 'association_import_cancel' . $stash->id,
                icon: 'xmark',
                variant: 'is-warning',
            ),
            $this->back($backRoute, $backRoute === 'app_admin_association_import' ? [] : ['id' => $stash->id]),
        ]);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function back(string $route, array $parameters = []): AdminTopActionButton
    {
        return new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $this->generateUrl($route, $parameters),
            icon: 'arrow-left',
        );
    }
}
