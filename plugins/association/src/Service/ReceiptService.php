<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\FinanceChanged;
use Plugin\Association\Emails\ReceiptReady;
use Plugin\Association\Entity\Contact;
use Plugin\Association\Entity\Donation;
use Plugin\Association\Entity\DonationKind;
use Plugin\Association\Entity\ExemptionNotice;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\Receipt;
use Plugin\Association\Entity\ReceiptKind;
use Plugin\Association\Finance\AmountInWords;
use Plugin\Association\Repository\DonationRepository;
use Plugin\Association\Repository\ExemptionNoticeRepository;
use Plugin\Association\Repository\ReceiptRepository;
use Plugin\Association\Twig\MoneyRuntime;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;

readonly class ReceiptService
{
    public const string RECEIPT_LOCALE = 'de';

    public function __construct(
        private ReceiptRepository $receipts,
        private DonationRepository $donations,
        private ExemptionNoticeRepository $exemptions,
        private BylawsService $bylaws,
        private AmountInWords $words,
        private MoneyRuntime $money,
        private Environment $twig,
        private ReceiptReady $readyMail,
        private UrlGeneratorInterface $urlGenerator,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private Connection $connection,
        private ClockInterface $clock,
    ) {}

    public function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    /**
     * @return list<Receipt>
     */
    public function all(Organization $organization): array
    {
        return $this->receipts->findForOrganization($organization);
    }

    public function find(Organization $organization, int $id): ?Receipt
    {
        return $this->receipts->findOneOfOrganization($organization, $id);
    }

    /**
     * @return list<Receipt>
     */
    public function ofMember(Member $member): array
    {
        return $member->getId() === null ? [] : $this->receipts->findForMember($member);
    }

    /**
     * @return list<Donation>
     */
    public function donationsOf(Receipt $receipt): array
    {
        return $this->donations->findForReceipt($receipt);
    }

    /**
     * @return list<ExemptionNotice>
     */
    public function exemptionNotices(Organization $organization): array
    {
        return $this->exemptions->findForOrganization($organization);
    }

    public function latestNotice(Organization $organization): ?ExemptionNotice
    {
        return $organization->getId() === null ? null : $this->exemptions->findLatest($organization);
    }

    public function draftNotice(Organization $organization): ExemptionNotice
    {
        $notice = new ExemptionNotice($organization, $this->today(), $this->clock->now());
        $latest = $this->latestNotice($organization);
        if ($latest !== null) {
            $notice->setKind($latest->getKind());
            $notice->setTaxOffice($latest->getTaxOffice());
            $notice->setTaxNumber($latest->getTaxNumber());
            $notice->setPurposes($latest->getPurposes());
        }

        return $notice;
    }

    public function recordNotice(ExemptionNotice $notice, ?User $actor): void
    {
        $notice->setRecordedBy((string) $actor?->getName());
        $this->entityManager->persist($notice);
        $this->entityManager->flush();
        $this->activity->log(FinanceChanged::TYPE, $actor, ['change' => FinanceChanged::EXEMPTION_RECORDED, 'id' => (int) $notice->getId()]);
    }

    public function issuesReceipts(Organization $organization): bool
    {
        return $this->bylaws->rulebook($organization)->issuesReceipts();
    }

    public function lastReceiptDay(Organization $organization): ?DateTimeImmutable
    {
        $notice = $this->latestNotice($organization);

        return $notice === null ? null : $this->bylaws->rulebook($organization)->lastReceiptDay($notice);
    }

    /**
     * @param list<Donation> $receiptable
     * @return list<array{key: string, member: ?Member, donor: ?Contact, year: int, donations: list<Donation>, total: int}>
     */
    public function collectiveCandidates(Organization $organization, array $receiptable): array
    {
        $groups = [];
        foreach ($receiptable as $donation) {
            if ($donation->getKind() === DonationKind::InKind) {
                continue;
            }
            $year = (int) $donation->getReceivedOn()->format('Y');
            $key = sprintf(
                '%s%d-%d',
                $donation->getMember() === null ? 'd' : 'm',
                (int) ($donation->getMember()?->getId() ?? $donation->getContact()?->getId()),
                $year,
            );
            $groups[$key] ??= [
                'key' => $key,
                'member' => $donation->getMember(),
                'donor' => $donation->getContact(),
                'year' => $year,
                'donations' => [],
                'total' => 0,
            ];
            $groups[$key]['donations'][] = $donation;
            $groups[$key]['total'] += $donation->getAmount();
        }

        return array_values(array_filter($groups, static fn(array $group): bool => count($group['donations']) > 1));
    }

    /**
     * @param list<Donation> $donations
     * @return list<TranslatableMessage>
     */
    public function refusals(Organization $organization, ReceiptKind $kind, array $donations): array
    {
        if (!$this->issuesReceipts($organization)) {
            return [new TranslatableMessage('association_admin_receipts.refused_jurisdiction')];
        }
        $refusals = [];
        $lastDay = $this->lastReceiptDay($organization);
        if ($lastDay === null) {
            $refusals[] = new TranslatableMessage('association_admin_receipts.refused_no_notice');
        } elseif ($this->today() > $lastDay) {
            $refusals[] = new TranslatableMessage('association_admin_receipts.refused_window', ['%date%' => $lastDay->format('Y-m-d')]);
        }
        if ($donations === []) {
            return [...$refusals, new TranslatableMessage('association_admin_receipts.refused_empty')];
        }
        $first = $donations[0];
        foreach ($donations as $donation) {
            if ($donation->getReceipt() !== null && !$donation->getReceipt()->isCancelled()) {
                $refusals[] = new TranslatableMessage('association_admin_receipts.refused_receipted');
            }
            $sameDonor = $donation->getMember() === $first->getMember() && $donation->getContact() === $first->getContact();
            $sameYear = $donation->getReceivedOn()->format('Y') === $first->getReceivedOn()->format('Y');
            if (!$sameDonor || !$sameYear) {
                $refusals[] = new TranslatableMessage('association_admin_receipts.refused_mixed');
            }
            if ($donation->getKind() === DonationKind::InKind && $kind !== ReceiptKind::InKind) {
                $refusals[] = new TranslatableMessage('association_admin_receipts.refused_in_kind');
            }
        }
        if ($kind !== ReceiptKind::MoneyCollective && count($donations) > 1) {
            $refusals[] = new TranslatableMessage('association_admin_receipts.refused_mixed');
        }
        if ($kind === ReceiptKind::InKind && $first->getKind() !== DonationKind::InKind) {
            $refusals[] = new TranslatableMessage('association_admin_receipts.refused_in_kind');
        }
        [$name, $address] = $this->donorIdentity($first->getMember(), $first->getContact());
        if (trim($name) === '' || trim($address) === '') {
            $refusals[] = new TranslatableMessage('association_admin_receipts.refused_address');
        }

        return array_values(array_unique($refusals, SORT_REGULAR));
    }

    /**
     * @param list<Donation> $donations
     */
    public function render(Organization $organization, ReceiptKind $kind, array $donations, string $number, DateTimeImmutable $issuedOn): string
    {
        $rulebook = $this->bylaws->rulebook($organization);
        $template = $rulebook->receiptTemplate($kind);
        $notice = $this->latestNotice($organization);
        if ($template === null || $notice === null || $donations === []) {
            return '';
        }
        $first = $donations[0];
        [$name, $address] = $this->donorIdentity($first->getMember(), $first->getContact());
        $total = 0;
        $hasWaiver = false;
        $rows = [];
        foreach ($donations as $donation) {
            $total += $donation->getAmount();
            $hasWaiver = $hasWaiver || $donation->getKind() === DonationKind::Waiver;
            $rows[] = [
                'date' => $donation->getReceivedOn()->format('d.m.Y'),
                'waiver' => $donation->getKind() === DonationKind::Waiver,
                'amount' => $this->euro($donation->getAmount()),
            ];
        }
        $year = (int) $first->getReceivedOn()->format('Y');
        $machine = $organization->getMachineReceiptsNotifiedOn();
        $machineAllowed = $machine !== null && $kind !== ReceiptKind::InKind && !$hasWaiver;

        return $this->twig->render($template, [
            'number' => $number,
            'issuer' => $organization->getName(),
            'issuerAddress' => (string) ($organization->getPostalAddress() ?? $organization->getSeat()),
            'donorName' => $name,
            'donorAddress' => $address,
            'amount' => $this->euro($total),
            'words' => $this->words->german($total),
            'date' => $first->getReceivedOn()->format('d.m.Y'),
            'periodFrom' => sprintf('01.01.%d', $year),
            'periodTo' => sprintf('31.12.%d', $year),
            'waiver' => $first->getKind() === DonationKind::Waiver,
            'rows' => $rows,
            'description' => (string) $first->getDescription(),
            'valuation' => (string) $first->getValuation(),
            'origin' => $first->getOrigin()?->value,
            'notice' => $notice->snapshot(),
            'noticeDate' => $notice->getIssuedOn()->format('d.m.Y'),
            'determination' => $notice->getKind()->value === 'determination',
            'place' => (string) $organization->getSeat(),
            'issuedOn' => $issuedOn->format('d.m.Y'),
            'machine' => $machineAllowed ? $machine->format('d.m.Y') : null,
        ]);
    }

    /**
     * @param list<Donation> $donations
     * @return Receipt|list<TranslatableMessage>
     */
    public function issue(Organization $organization, ReceiptKind $kind, array $donations, ?User $actor): Receipt|array
    {
        $refusals = $this->refusals($organization, $kind, $donations);
        if ($refusals !== []) {
            return $refusals;
        }

        $receipt = $this->entityManager->wrapInTransaction(function () use ($organization, $kind, $donations, $actor): Receipt {
            $this->connection->fetchOne('SELECT id FROM plg_association_organization WHERE id = ? FOR UPDATE', [(int) $organization->getId()]);
            $issuedOn = $this->today();
            $year = (int) $issuedOn->format('Y');
            $sequence = $this->receipts->highestSequence($organization, $year) + 1;
            $number = sprintf('%d/%04d', $year, $sequence);
            $first = $donations[0];
            $total = 0;
            $replaces = null;
            foreach ($donations as $donation) {
                $total += $donation->getAmount();
                $replaces ??= $donation->getReceipt();
            }
            $receipt = new Receipt(
                $organization,
                $year,
                $sequence,
                $kind,
                $first->getMember(),
                $first->getContact(),
                $total,
                $issuedOn,
                (string) $actor?->getName(),
                $this->render($organization, $kind, $donations, $number, $issuedOn),
                (string) $this->bylaws->rulebook($organization)->receiptTemplateVersion(),
                $this->bylaws->rulebook($organization)->version(),
                $this->latestNotice($organization)?->snapshot() ?? [],
                $this->clock->now(),
            );
            $receipt->setReplaces($replaces);
            $this->entityManager->persist($receipt);
            foreach ($donations as $donation) {
                $donation->setReceipt($receipt);
            }
            $this->entityManager->flush();

            return $receipt;
        });
        $this->activity->log(FinanceChanged::TYPE, $actor, ['change' => FinanceChanged::RECEIPT_ISSUED, 'id' => (int) $receipt->getId()]);
        $this->notifyDonor($receipt);

        return $receipt;
    }

    public function cancel(Receipt $receipt, string $reason, ?User $actor): bool
    {
        if ($receipt->isCancelled()) {
            return false;
        }
        $receipt->cancel($this->today(), mb_substr($reason, 0, 191));
        $this->entityManager->flush();
        $this->activity->log(FinanceChanged::TYPE, $actor, ['change' => FinanceChanged::RECEIPT_CANCELLED, 'id' => (int) $receipt->getId()]);

        return true;
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function donorIdentity(?Member $member, ?Contact $donor): array
    {
        if ($member !== null) {
            $city = trim(sprintf('%s %s', (string) $member->getPostalCode(), (string) $member->getCity()));
            $street = (string) $member->getStreet();
            $address = $street !== '' && $city !== '' ? $street . ', ' . $city : '';

            return [$member->getDisplayName(), $address];
        }
        if ($donor !== null) {
            $city = trim(sprintf('%s %s', (string) $donor->getPostalCode(), (string) $donor->getCity()));
            $street = (string) $donor->getStreet();
            $address = $street !== '' && $city !== '' ? $street . ', ' . $city : '';

            return [$donor->getName(), $address];
        }

        return ['', ''];
    }

    private function notifyDonor(Receipt $receipt): void
    {
        $user = $receipt->getMember()?->getUser();
        if ($user === null) {
            return;
        }
        $this->readyMail->send([
            'address' => $user->getEmail(),
            'locale' => $user->getLocale(),
            'vars' => [
                'name' => (string) $receipt->getMember()?->getFirstName(),
                'association' => $receipt->getOrganization()->getName(),
                'number' => $receipt->getNumber(),
                'total' => $this->money->format($receipt->getTotal(), $receipt->getOrganization()->getCurrency(), $user->getLocale()),
                'link' => $this->urlGenerator->generate(
                    'app_association_payments_receipt',
                    ['id' => $receipt->getId(), '_locale' => $user->getLocale()],
                    UrlGeneratorInterface::ABSOLUTE_URL,
                ),
            ],
        ]);
    }

    private function euro(int $minorUnits): string
    {
        return $this->money->format($minorUnits, 'EUR', self::RECEIPT_LOCALE);
    }
}
