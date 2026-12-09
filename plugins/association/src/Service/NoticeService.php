<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Module\Email\Contract\DateValue;
use Plugin\Association\Activity\Messages\FinanceChanged;
use Plugin\Association\Emails\DuesNotice;
use Plugin\Association\Emails\PreNotification;
use Plugin\Association\Emails\Reminder;
use Plugin\Association\Entity\Charge;
use Plugin\Association\Entity\Debit;
use Plugin\Association\Entity\DeliveryChannel;
use Plugin\Association\Entity\DuesRun;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Notice;
use Plugin\Association\Entity\NoticeKind;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\PaymentMethod;
use Plugin\Association\Repository\NoticeRepository;
use Plugin\Association\Sepa\Iban;
use Plugin\Association\Twig\MoneyRuntime;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class NoticeService
{
    public function __construct(
        private NoticeRepository $notices,
        private ChargeService $ledger,
        private MandateService $mandates,
        private Iban $iban,
        private DuesNotice $duesMail,
        private PreNotification $preNotificationMail,
        private Reminder $reminderMail,
        private MoneyRuntime $money,
        private TranslatorInterface $translator,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    public function find(Organization $organization, int $id): ?Notice
    {
        return $this->notices->findOneOfOrganization($organization, $id);
    }

    /**
     * @return list<Notice>
     */
    public function ofPayer(Member $payer, ?NoticeKind $kind = null): array
    {
        return $payer->getId() === null ? [] : $this->notices->findForPayer($payer, $kind);
    }

    /**
     * @return list<Notice>
     */
    public function forRun(DuesRun $run): array
    {
        return $this->notices->findForRun($run);
    }

    /**
     * @return list<Notice>
     */
    public function unsentLetters(Organization $organization, NoticeKind $kind): array
    {
        return $this->notices->findUnsentLetters($organization, $kind);
    }

    /**
     * @param list<Charge> $charges
     */
    public function create(Member $payer, NoticeKind $kind, array $charges, int $amount, DateTimeImmutable $dueOn): Notice
    {
        $hasEmail = trim((string) $payer->getEmail()) !== '';
        $notice = new Notice($payer, $kind, $charges, $amount, $dueOn, $hasEmail ? DeliveryChannel::Email : DeliveryChannel::Letter, $this->clock->now());
        $this->entityManager->persist($notice);

        return $notice;
    }

    /**
     * @param array{debit?: Debit} $context
     */
    public function send(Notice $notice, array $context = []): bool
    {
        if ($notice->getChannel() !== DeliveryChannel::Email || $notice->isSent()) {
            return false;
        }

        $payer = $notice->getPayer();
        $locale = $this->localeOf($payer);
        $organization = $notice->getOrganization();
        $vars = [
            'name' => $payer->getFirstName(),
            'association' => $organization->getName(),
            'total' => $this->money->format($notice->getAmount(), $organization->getCurrency(), $locale),
            'dueOn' => DateValue::date($notice->getDueOn()),
            'lines' => $this->lines($notice->getCharges(), $locale),
            'account' => $this->accountLine($organization),
        ];
        $mail = $this->reminderMail;
        if ($notice->getKind() === NoticeKind::Dues) {
            $mail = $this->duesMail;
            $vars['reference'] = $this->referencesOf($notice->getCharges());
        } elseif ($notice->getKind() === NoticeKind::PreNotification) {
            $mail = $this->preNotificationMail;
            $mandate = ($context['debit'] ?? null)?->getMandate() ?? $this->mandates->usableFor($payer, $notice->getDueOn());
            $vars['mandateReference'] = (string) $mandate?->getReference();
            $vars['creditorId'] = (string) $organization->getCreditorId();
            $vars['account'] = $mandate === null ? '-' : $this->mandates->maskedIban($mandate);
        } else {
            $vars['level'] = (string) $notice->getLevel();
        }

        $queued = $mail->send(['address' => $payer->getEmail(), 'locale' => $locale, 'vars' => $vars]);
        if ($queued < 1) {
            return false;
        }
        $notice->markSent($this->today());
        $this->entityManager->flush();

        return true;
    }

    /**
     * @return array{mailed: int, letters: int}
     */
    public function sendDuesNotices(DuesRun $run, ?User $actor): array
    {
        $counts = ['mailed' => 0, 'letters' => 0];
        $known = [];
        foreach ($this->forRun($run) as $notice) {
            $known[(int) $notice->getPayer()->getId()] = true;
        }
        $byPayer = [];
        foreach ($this->ledger->rows($run->getOrganization(), $this->chargesOf($run)) as $row) {
            $charge = $row['charge'];
            $payerId = (int) $charge->getPayer()->getId();
            $isTransfer = $charge->getMethod() === PaymentMethod::Transfer && $row['open'] > 0;
            if ($isTransfer && !isset($known[$payerId])) {
                $byPayer[$payerId][] = $row;
            }
        }
        foreach ($byPayer as $rows) {
            $charges = [];
            $total = 0;
            foreach ($rows as $row) {
                $charges[] = $row['charge'];
                $total += $row['open'];
            }
            $notice = $this->create($charges[0]->getPayer(), NoticeKind::Dues, $charges, $total, $run->getDueOn());
            $notice->setRun($run);
            $this->entityManager->flush();
            $mailed = $this->send($notice);
            $counts[$mailed ? 'mailed' : 'letters']++;
        }
        $this->logSent($run->getOrganization(), $counts['mailed'] + $counts['letters'], $actor);

        return $counts;
    }

    public function markSent(Notice $notice, DateTimeImmutable $sentOn, ?User $actor): void
    {
        if ($notice->isSent()) {
            return;
        }
        $notice->markSent($sentOn);
        $this->entityManager->flush();
        $this->logSent($notice->getOrganization(), 1, $actor);
    }

    public function logSent(Organization $organization, int $count, ?User $actor): void
    {
        if ($count > 0) {
            $this->activity->log(FinanceChanged::TYPE, $actor, [
                'change' => FinanceChanged::NOTICES_SENT,
                'id' => (int) $organization->getId(),
                'count' => $count,
            ]);
        }
    }

    public function accountLine(Organization $organization): string
    {
        $iban = $organization->getIban();
        if ($iban === null || $iban === '') {
            return '-';
        }
        $holder = $organization->getCreditorName() ?? $organization->getName();

        return sprintf('%s, IBAN %s%s', $holder, $this->iban->format($iban), $organization->getBic() === null ? '' : ', BIC ' . $organization->getBic());
    }

    public function localeOf(Member $payer): string
    {
        return $payer->getUser()?->getLocale() ?? $this->translator->getLocale();
    }

    /**
     * @param list<Charge> $charges
     */
    public function referencesOf(array $charges): string
    {
        $references = [];
        foreach ($charges as $charge) {
            $references[] = $charge->getReference();
        }

        return implode(' ', $references);
    }

    /**
     * @param list<Charge> $charges
     */
    private function lines(array $charges, string $locale): string
    {
        $credited = $charges === [] ? [] : $this->ledger->credited($charges[0]->getOrganization());
        $items = '';
        foreach ($charges as $charge) {
            $items .= sprintf(
                '<li>%s: %s (%s) - %s</li>',
                htmlspecialchars($charge->getReference()),
                htmlspecialchars($charge->getDescription()),
                htmlspecialchars($charge->getMember()->getDisplayName()),
                htmlspecialchars($this->money->format($this->ledger->openOf($charge, $credited), $charge->getCurrency(), $locale)),
            );
        }

        return '<ul>' . $items . '</ul>';
    }

    /**
     * @return list<Charge>
     */
    private function chargesOf(DuesRun $run): array
    {
        return $this->ledger->ofRun($run);
    }
}
