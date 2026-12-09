<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\BooksChanged;
use Plugin\Association\Books\AllowanceKind;
use Plugin\Association\Emails\DeclarationCopy;
use Plugin\Association\Emails\DeclarationRequest;
use Plugin\Association\Entity\Allowance;
use Plugin\Association\Entity\AllowanceDeclaration;
use Plugin\Association\Entity\Category;
use Plugin\Association\Entity\Contact;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\MoneyAccount;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Jurisdiction\LegalValue;
use Plugin\Association\Repository\AllowanceDeclarationRepository;
use Plugin\Association\Repository\AllowanceRepository;
use Plugin\Association\Repository\ContactRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

readonly class AllowanceService
{
    public function __construct(
        private AllowanceRepository $allowances,
        private AllowanceDeclarationRepository $declarations,
        private ContactRepository $contacts,
        private BooksService $books,
        private ChartService $chart,
        private BylawsService $bylaws,
        private OfficeService $offices,
        private LegalValues $legalValues,
        private DeclarationRequest $requestMail,
        private DeclarationCopy $copyMail,
        private Environment $twig,
        private UrlGeneratorInterface $urlGenerator,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
    ) {}

    /**
     * @return list<AllowanceKind>
     */
    public function kinds(Organization $organization): array
    {
        return $this->bylaws->rulebook($organization)->allowanceKinds();
    }

    public function kind(Organization $organization, string $key): ?AllowanceKind
    {
        foreach ($this->kinds($organization) as $kind) {
            if ($kind->key === $key) {
                return $kind;
            }
        }

        return null;
    }

    public function kindLabel(string $key): string
    {
        return $this->translator->trans('association_admin_allowances.kind_' . $key);
    }

    /**
     * @return list<Allowance>
     */
    public function all(Organization $organization): array
    {
        return $this->allowances->findForOrganization($organization);
    }

    /**
     * @return list<Allowance>
     */
    public function ofYear(Organization $organization, int $year): array
    {
        return array_values(array_filter(
            $this->all($organization),
            static fn(Allowance $allowance): bool => (int) $allowance->getPaidOn()->format('Y') === $year,
        ));
    }

    /**
     * @return list<Contact>
     */
    public function contacts(Organization $organization): array
    {
        return $this->contacts->findForOrganization($organization);
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function violations(
        Organization $organization,
        ?Member $member,
        ?Contact $contact,
        string $kind,
        int $amount,
        DateTimeImmutable $paidOn,
        MoneyAccount $account,
    ): array {
        $violations = [];
        if (($member === null) === ($contact === null)) {
            $violations[] = new TranslatableMessage('association_admin_allowances.violation_recipient');
        }
        if ($this->kind($organization, $kind) === null) {
            $violations[] = new TranslatableMessage('association_admin_allowances.violation_kind');
        }
        if ($amount <= 0) {
            $violations[] = new TranslatableMessage('association_admin_books.violation_zero');
        }
        $category = $this->chart->categoryForRole($organization, Category::ALLOWANCE_ROLE . $kind);
        if ($category === null) {
            $violations[] = new TranslatableMessage('association_admin_allowances.violation_category');
        }

        return [...$violations, ...$this->books->bookingViolations($organization, $account, $paidOn, -max(1, $amount), $category, null)];
    }

    public function pay(
        Organization $organization,
        ?Member $member,
        ?Contact $contact,
        string $kind,
        string $activity,
        int $amount,
        DateTimeImmutable $paidOn,
        MoneyAccount $account,
        ?User $actor,
    ): Allowance {
        $allowance = new Allowance($organization, $member, $contact, $kind, $activity, $amount, $paidOn, (string) $actor?->getName(), $this->clock->now());
        $this->entityManager->persist($allowance);
        $category = $this->chart->categoryForRole($organization, Category::ALLOWANCE_ROLE . $kind);
        if ($category !== null) {
            $booking = $this->books->book(
                $organization,
                $account,
                $paidOn,
                -$amount,
                $category,
                null,
                sprintf('%s: %s', $this->kindLabel($kind), $activity),
                $allowance->getRecipientName(),
                $actor,
            );
            $allowance->setBooking($booking);
        }
        $this->entityManager->flush();
        $this->activity->log(BooksChanged::TYPE, $actor, ['change' => BooksChanged::ALLOWANCE_PAID, 'id' => (int) $allowance->getId()]);

        return $allowance;
    }

    public function limit(Organization $organization, string $kind, int $year): ?LegalValue
    {
        $legalKey = $this->kind($organization, $kind)?->legalKey;
        if ($legalKey === null) {
            return null;
        }
        $firstDay = new DateTimeImmutable(sprintf('%d-01-01', $year));

        return $this->legalValues->valueOn($organization->getJurisdiction(), $legalKey, $firstDay);
    }

    public function cap(Organization $organization, int $year): ?LegalValue
    {
        $key = $this->bylaws->rulebook($organization)->liabilityCapKey();
        if ($key === null) {
            return null;
        }
        $lastDay = new DateTimeImmutable(sprintf('%d-12-31', $year));

        return $this->legalValues->valueOn($organization->getJurisdiction(), $key, $lastDay);
    }

    /**
     * @return list<array{name: string, kind: string, paid: int, elsewhere: int, limit: ?LegalValue, excess: int, declaration: ?AllowanceDeclaration, member: ?Member, contact: ?Contact, bothKinds: bool, boardUnpaid: bool}>
     */
    public function yearRows(Organization $organization, int $year): array
    {
        $rows = [];
        $activities = [];
        foreach ($this->ofYear($organization, $year) as $allowance) {
            $key = $allowance->getRecipientKey() . '|' . $allowance->getKind();
            $rows[$key] ??= [
                'name' => $allowance->getRecipientName(),
                'kind' => $allowance->getKind(),
                'paid' => 0,
                'elsewhere' => 0,
                'limit' => $this->limit($organization, $allowance->getKind(), $year),
                'excess' => 0,
                'declaration' => $this->declarationFor($organization, $allowance->getMember(), $allowance->getContact(), $allowance->getKind(), $year),
                'member' => $allowance->getMember(),
                'contact' => $allowance->getContact(),
                'bothKinds' => false,
                'boardUnpaid' => false,
            ];
            $rows[$key]['paid'] += $allowance->getAmount();
            $activity = mb_strtolower(trim($allowance->getActivity()));
            $activities[$allowance->getRecipientKey()][$activity][$allowance->getKind()] = true;
            if ($this->isBoardPayWithoutBylaws($allowance)) {
                $rows[$key]['boardUnpaid'] = true;
            }
        }
        foreach ($rows as $key => $row) {
            $declaration = $row['declaration'];
            $elsewhere = $declaration?->isSigned() === true ? $declaration->getElsewhere() : 0;
            $available = max(0, (int) $row['limit']?->value - $elsewhere);
            $rows[$key]['elsewhere'] = $elsewhere;
            $rows[$key]['excess'] = $row['limit'] === null ? 0 : max(0, $row['paid'] - $available);
            $recipient = explode('|', $key)[0];
            foreach ($activities[$recipient] ?? [] as $kinds) {
                if (count($kinds) > 1) {
                    $rows[$key]['bothKinds'] = true;
                }
            }
        }

        return array_values($rows);
    }

    /**
     * @return list<array{member: Member, paid: int, cap: ?LegalValue, over: bool}>
     */
    public function capRows(Organization $organization, int $year): array
    {
        $cap = $this->cap($organization, $year);
        $rows = [];
        foreach ($this->ofYear($organization, $year) as $allowance) {
            $member = $allowance->getMember();
            if ($member === null || !in_array($member, $this->offices->boardMembersOn($organization, $allowance->getPaidOn()), true)) {
                continue;
            }
            $id = (int) $member->getId();
            $rows[$id] ??= ['member' => $member, 'paid' => 0, 'cap' => $cap, 'over' => false];
            $rows[$id]['paid'] += $allowance->getAmount();
            $rows[$id]['over'] = $cap !== null && $rows[$id]['paid'] > $cap->value;
        }

        return array_values($rows);
    }

    public function isBoardPayWithoutBylaws(Allowance $allowance): bool
    {
        $member = $allowance->getMember();
        $organization = $allowance->getOrganization();
        if ($member === null || !in_array($member, $this->offices->boardMembersOn($organization, $allowance->getPaidOn()), true)) {
            return false;
        }

        return !$this->bylaws->parametersInForceOn($organization, $allowance->getPaidOn())->board->paid;
    }

    public function countMissingDeclarations(Organization $organization): int
    {
        $year = (int) $this->books->today()->format('Y');
        $missing = 0;
        foreach ($this->yearRows($organization, $year) as $row) {
            if ($row['declaration']?->isSigned() !== true) {
                ++$missing;
            }
        }

        return $missing;
    }

    /**
     * @return list<AllowanceDeclaration>
     */
    public function declarations(Organization $organization): array
    {
        return $this->declarations->findForOrganization($organization);
    }

    public function findDeclaration(Organization $organization, int $id): ?AllowanceDeclaration
    {
        return $this->declarations->findOneOfOrganization($organization, $id);
    }

    public function declarationFor(Organization $organization, ?Member $member, ?Contact $contact, string $kind, int $year): ?AllowanceDeclaration
    {
        return $this->declarations->findOneBy(['organization' => $organization, 'member' => $member, 'contact' => $contact, 'kind' => $kind, 'year' => $year]);
    }

    /**
     * @return list<AllowanceDeclaration>
     */
    public function openDeclarationsOf(Member $member): array
    {
        return $this->declarations->findBy(['member' => $member, 'signedOn' => null], ['year' => 'DESC']);
    }

    /**
     * @return list<AllowanceDeclaration>
     */
    public function declarationsOf(Member $member): array
    {
        return $this->declarations->findBy(['member' => $member], ['year' => 'DESC', 'id' => 'ASC']);
    }

    public function request(Organization $organization, ?Member $member, ?Contact $contact, string $kind, int $year, ?User $actor): AllowanceDeclaration
    {
        $declaration = $this->declarationFor($organization, $member, $contact, $kind, $year);
        if ($declaration === null) {
            $declaration = new AllowanceDeclaration($organization, $member, $contact, $kind, $year, $this->clock->now());
            $this->entityManager->persist($declaration);
        }
        if (!$declaration->isSigned()) {
            $declaration->setRequestedOn($this->books->today());
            $this->entityManager->flush();
            $this->mail($declaration, false);
        }

        return $declaration;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function signViolations(AllowanceDeclaration $declaration, int $elsewhere): array
    {
        if ($declaration->isSigned()) {
            return [new TranslatableMessage('association_admin_allowances.violation_signed')];
        }
        if ($elsewhere < 0) {
            return [new TranslatableMessage('association_admin_books.violation_zero')];
        }

        return [];
    }

    public function sign(AllowanceDeclaration $declaration, int $elsewhere, DateTimeImmutable $signedOn, bool $online, ?User $actor): void
    {
        $declaration->setElsewhere($elsewhere);
        $body = $this->render($declaration, $signedOn, $online);
        $declaration->sign($signedOn, $online, $body, hash('sha256', $body), (string) $actor?->getName());
        $this->entityManager->flush();
        $this->activity->log(BooksChanged::TYPE, $actor, ['change' => BooksChanged::DECLARATION_SIGNED, 'id' => (int) $declaration->getId()]);
        if ($online) {
            $this->mail($declaration, true);
        }
    }

    public function render(AllowanceDeclaration $declaration, DateTimeImmutable $signedOn, bool $online): string
    {
        $organization = $declaration->getOrganization();

        return $this->twig->render('@Association/books/declaration.html.twig', [
            'organization' => $organization,
            'declaration' => $declaration,
            'kindLabel' => $this->kindLabel($declaration->getKind()),
            'limit' => $this->limit($organization, $declaration->getKind(), $declaration->getYear()),
            'signedOn' => $signedOn,
            'online' => $online,
            'currency' => $organization->getCurrency(),
        ]);
    }

    public function refreeze(AllowanceDeclaration $declaration): void
    {
        $signedOn = $declaration->getSignedOn();
        if ($signedOn === null) {
            return;
        }
        $body = $this->render($declaration, $signedOn, $declaration->isOnline());
        $declaration->replaceBody($body, hash('sha256', $body));
    }

    private function mail(AllowanceDeclaration $declaration, bool $copy): void
    {
        $user = $declaration->getMember()?->getUser();
        if ($user === null) {
            return;
        }
        $context = [
            'address' => $user->getEmail(),
            'locale' => $user->getLocale(),
            'vars' => [
                'name' => (string) $declaration->getMember()?->getFirstName(),
                'association' => $declaration->getOrganization()->getName(),
                'year' => (string) $declaration->getYear(),
                'kind' => $this->translator->trans('association_admin_allowances.kind_' . $declaration->getKind(), [], null, $user->getLocale()),
                'link' => $this->urlGenerator->generate(
                    'app_association_payments_declaration',
                    ['id' => $declaration->getId(), '_locale' => $user->getLocale()],
                    UrlGeneratorInterface::ABSOLUTE_URL,
                ),
            ],
        ];
        if ($copy) {
            $this->copyMail->send($context);

            return;
        }
        $this->requestMail->send($context);
    }
}
