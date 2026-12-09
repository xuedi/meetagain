<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Module\Email\Contract\DateValue;
use Plugin\Association\Activity\Messages\FinanceChanged;
use Plugin\Association\Emails\MandateCopy;
use Plugin\Association\Entity\Mandate;
use Plugin\Association\Entity\MandateChannel;
use Plugin\Association\Entity\MandateState;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\MandateRepository;
use Plugin\Association\Security\FinanceCipher;
use Plugin\Association\Sepa\Iban;
use Plugin\Association\Sepa\Scheme;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class MandateService
{
    public const string REASON_REPLACED = 'replaced';

    public function __construct(
        private MandateRepository $mandates,
        private FinanceCipher $cipher,
        private Scheme $scheme,
        private Iban $iban,
        private MandateCopy $copy,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private TranslatorInterface $translator,
    ) {}

    public function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    /**
     * @return list<Mandate>
     */
    public function all(Organization $organization): array
    {
        return $this->mandates->findForOrganization($organization);
    }

    public function find(Organization $organization, int $id): ?Mandate
    {
        return $this->mandates->findOneOfOrganization($organization, $id);
    }

    /**
     * @return list<Mandate>
     */
    public function ofPayer(Member $payer): array
    {
        return $payer->getId() === null ? [] : $this->mandates->findForPayer($payer);
    }

    public function stateOf(Mandate $mandate, ?DateTimeImmutable $day = null): MandateState
    {
        $date = ($day ?? $this->today())->format('Y-m-d');
        if ($mandate->getRevokedOn() !== null && $mandate->getRevokedOn()->format('Y-m-d') <= $date) {
            return MandateState::Revoked;
        }
        if ($mandate->getUnusableOn() !== null && $mandate->getUnusableOn()->format('Y-m-d') <= $date) {
            return MandateState::Unusable;
        }
        if ($this->lapsesOn($mandate)->format('Y-m-d') < $date) {
            return MandateState::Lapsed;
        }

        return MandateState::Usable;
    }

    public function lapsesOn(Mandate $mandate): DateTimeImmutable
    {
        return $this->scheme->lapsesAfter($mandate->getLastUsedOn() ?? $mandate->getSignedOn());
    }

    public function usableFor(Member $payer, ?DateTimeImmutable $day = null): ?Mandate
    {
        foreach ($this->ofPayer($payer) as $mandate) {
            if ($this->stateOf($mandate, $day) === MandateState::Usable) {
                return $mandate;
            }
        }

        return null;
    }

    public function latestOf(Member $payer): ?Mandate
    {
        $mandates = $this->ofPayer($payer);

        return $this->usableFor($payer) ?? $mandates[0] ?? null;
    }

    public function maskedIban(Mandate $mandate): string
    {
        $iban = $this->cipher->ibanOf($mandate);

        return $iban === null ? '-' : $this->iban->mask($iban);
    }

    public function ibanOf(Mandate $mandate): ?string
    {
        return $this->cipher->ibanOf($mandate);
    }

    public function formattedIban(Mandate $mandate): string
    {
        $iban = $this->cipher->ibanOf($mandate);

        return $iban === null ? '-' : $this->iban->format($iban);
    }

    public function payerByIban(Organization $organization, string $iban): ?Member
    {
        foreach ($this->all($organization) as $mandate) {
            if ($this->iban->same($this->cipher->ibanOf($mandate), $iban)) {
                return $mandate->getPayer();
            }
        }

        return null;
    }

    public function nextReference(Member $payer): string
    {
        $organization = $payer->getOrganization();
        $sequence = 1;
        do {
            $reference = sprintf('%s-%d-M%d', $organization->getReferencePrefix(), $payer->getMemberNumber(), $sequence);
            ++$sequence;
        } while ($organization->getId() !== null && $this->mandates->referenceExists($organization, $reference));

        return $reference;
    }

    public function draft(Member $payer, MandateChannel $channel): Mandate
    {
        $mandate = new Mandate($payer, $this->nextReference($payer), $this->today(), $channel, $this->clock->now());
        $mandate->setHolder(mb_substr($payer->getDisplayName(), 0, 70));

        return $mandate;
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function violations(Mandate $mandate, string $iban): array
    {
        $violations = [];
        if (!$this->scheme->isReference($mandate->getReference())) {
            $violations[] = new TranslatableMessage('association_admin_mandates.violation_reference_characters');
        }
        $holder = $this->mandates->findOneByReference($mandate->getOrganization(), $mandate->getReference());
        if ($holder !== null && $holder !== $mandate) {
            $violations[] = new TranslatableMessage('association_admin_mandates.violation_reference_taken', ['%reference%' => $mandate->getReference()]);
        }
        if ($mandate->getSignedOn() > $this->today()) {
            $violations[] = new TranslatableMessage('association_admin_mandates.violation_signed_future');
        }
        if (!$this->isEea($iban) && !$this->hasAddress($mandate->getPayer())) {
            $violations[] = new TranslatableMessage('association_admin_mandates.violation_address_needed');
        }

        return $violations;
    }

    public function isEea(string $iban): bool
    {
        return $this->scheme->isEea($this->iban->country($iban));
    }

    public function hasAddress(Member $payer): bool
    {
        $city = trim((string) $payer->getCity());
        $postalCode = trim((string) $payer->getPostalCode());

        return $city !== '' && $postalCode !== '';
    }

    public function record(Mandate $mandate, string $iban, ?User $actor): void
    {
        $this->cipher->setIban($mandate, $this->iban->normalise($iban));
        foreach ($this->ofPayer($mandate->getPayer()) as $other) {
            if ($other !== $mandate && $other->getRevokedOn() === null) {
                $other->revoke($this->today(), self::REASON_REPLACED);
            }
        }
        $this->entityManager->persist($mandate);
        $this->entityManager->flush();
        $change = $mandate->getChannel() === MandateChannel::Online ? FinanceChanged::MANDATE_GRANTED : FinanceChanged::MANDATE_RECORDED;
        $this->log($mandate, $change, $actor);
    }

    public function updateReference(Mandate $mandate, ?User $actor): void
    {
        $this->entityManager->flush();
        $this->log($mandate, FinanceChanged::MANDATE_RECORDED, $actor);
    }

    public function grantOnline(Member $payer, string $holder, string $iban, User $actor, string $locale): Mandate
    {
        $mandate = $this->draft($payer, MandateChannel::Online);
        $mandate->setHolder(mb_substr($holder, 0, 70));
        $this->record($mandate, $iban, $actor);
        $organization = $payer->getOrganization();
        $creditor = $organization->getCreditorName() ?? $organization->getName();
        $this->copy->send([
            'address' => $payer->getEmail() ?? $actor->getEmail(),
            'locale' => $locale,
            'vars' => [
                'name' => $payer->getFirstName(),
                'association' => $organization->getName(),
                'reference' => $mandate->getReference(),
                'creditorId' => (string) $organization->getCreditorId(),
                'holder' => $mandate->getHolder(),
                'account' => $this->iban->format($iban),
                'signedOn' => DateValue::date($mandate->getSignedOn()),
                'mandateText' => $this->translator->trans('association_mandate.text', ['%creditor%' => $creditor], null, $locale),
            ],
        ]);

        return $mandate;
    }

    public function mayOfferOnline(Organization $organization): bool
    {
        return $organization->isOnlineMandates() && $organization->collectsDebits();
    }

    public function revoke(Mandate $mandate, DateTimeImmutable $on, string $reason, ?User $actor): void
    {
        $mandate->revoke($on, $reason);
        $this->entityManager->flush();
        $this->log($mandate, FinanceChanged::MANDATE_REVOKED, $actor);
    }

    public function retainedUntil(Member $payer): ?DateTimeImmutable
    {
        $until = null;
        foreach ($this->ofPayer($payer) as $mandate) {
            $lastUse = $mandate->getLastUsedOn();
            if ($lastUse === null) {
                continue;
            }
            $retained = $this->scheme->retainedUntil($lastUse);
            $until = $until === null || $retained > $until ? $retained : $until;
        }

        return $until;
    }

    public function forgetAccounts(Member $payer): void
    {
        foreach ($this->ofPayer($payer) as $mandate) {
            $mandate->forgetAccount();
        }
    }

    private function log(Mandate $mandate, string $change, ?User $actor): void
    {
        $this->activity->log(FinanceChanged::TYPE, $actor, [
            'change' => $change,
            'id' => (int) $mandate->getId(),
            'member_number' => $mandate->getPayer()->getMemberNumber(),
        ]);
    }
}
