<?php declare(strict_types=1);

namespace Plugin\Association\Controller\Admin;

use App\Admin\Top\Actions\AdminTopActionButton;
use App\Admin\Top\AdminTop;
use App\Admin\Top\Infos\AdminTopInfoHtml;
use App\Entity\User;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\OrganizationService;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Contracts\Translation\TranslatorInterface;

abstract class AbstractFinanceController extends AbstractTabController
{
    public function __construct(
        TranslatorInterface $translator,
        string $activeTab,
        protected readonly OrganizationService $organizations,
    ) {
        parent::__construct($translator, $activeTab);
    }

    protected function organization(): Organization
    {
        $organization = $this->organizations->current();
        if ($organization === null) {
            throw new NotFoundHttpException('No association in this scope.');
        }

        return $organization;
    }

    protected function mayManageFinances(Request $request): bool
    {
        if ($request->isMethod('POST')) {
            $this->denyAccessUnlessGranted(RegisterChecker::FINANCE_ATTRIBUTE);
        }

        return $this->isGranted(RegisterChecker::FINANCE_ATTRIBUTE);
    }

    protected function requireToken(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    protected function actor(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }

    /**
     * @param list<TranslatableMessage> $violations
     */
    protected function addErrors(FormInterface $form, array $violations): void
    {
        foreach ($violations as $violation) {
            $form->addError(new FormError($violation->trans($this->translator)));
        }
    }

    /**
     * @param list<TranslatableMessage> $messages
     */
    protected function flashAll(array $messages): void
    {
        foreach ($messages as $message) {
            $this->addFlash('error', $message->trans($this->translator));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function moneyOptions(Organization $organization, string $label, bool $required = true): array
    {
        return [
            'label' => $label,
            'currency' => $organization->getCurrency(),
            'divisor' => 100,
            'input' => 'integer',
            'required' => $required,
            'html5' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function dateOptions(string $label): array
    {
        return [
            'label' => $label,
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'html5' => false,
            'format' => 'yyyy-MM-dd',
            'constraints' => [new NotNull()],
        ];
    }

    /**
     * @param array<string, int|string|null> $parameters
     */
    protected function back(string $route, array $parameters = []): AdminTopActionButton
    {
        return new AdminTopActionButton(
            label: $this->translator->trans('global.button_back'),
            target: $this->generateUrl($route, $parameters),
            icon: 'arrow-left',
        );
    }

    protected function summary(int $count, string $key): string
    {
        return sprintf('<strong>%d</strong>&nbsp;%s', $count, htmlspecialchars($this->translator->trans($key)));
    }

    protected function tag(string $variant, string $text): string
    {
        return sprintf('<span class="tag %s is-medium">%s</span>', $variant, htmlspecialchars($text));
    }

    protected function heading(string $text, string $suffix = ''): AdminTopInfoHtml
    {
        $html = sprintf('<strong>%s</strong>', htmlspecialchars($text));
        if ($suffix !== '') {
            $html .= '&nbsp;' . htmlspecialchars($suffix);
        }

        return new AdminTopInfoHtml($html);
    }

    /**
     * @param array<string, int|string> $parameters
     */
    protected function tagInfo(string $variant, string $key, array $parameters = []): AdminTopInfoHtml
    {
        $text = $this->translator->trans($key, $parameters);

        return new AdminTopInfoHtml($this->tag($variant, $text));
    }

    protected function formTop(string $titleKey, AdminTopActionButton $back): AdminTop
    {
        $heading = $this->heading($this->translator->trans($titleKey));

        return new AdminTop(info: [$heading], actions: [$back]);
    }
}
