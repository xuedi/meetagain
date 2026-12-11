<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\FinanceChanged;
use Plugin\Association\Entity\BankEntry;
use Plugin\Association\Entity\Contact;
use Plugin\Association\Entity\Donation;
use Plugin\Association\Entity\DonationKind;
use Plugin\Association\Entity\EntryAssignment;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\ContactRepository;
use Plugin\Association\Repository\DonationRepository;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Security\FinanceCipher;
use Plugin\Association\Sepa\Matcher;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;

readonly class DonationService
{
    public function __construct(
        private ContactRepository $donors,
        private DonationRepository $donations,
        private MemberRepository $members,
        private MandateService $mandates,
        private FinanceCipher $cipher,
        private Matcher $matcher,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    public function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }

    /**
     * @return list<Contact>
     */
    public function donors(Organization $organization): array
    {
        return $this->donors->findForOrganization($organization);
    }

    public function findDonor(Organization $organization, int $id): ?Contact
    {
        return $this->donors->findOneOfOrganization($organization, $id);
    }

    public function draftDonor(Organization $organization): Contact
    {
        return new Contact($organization, $this->clock->now());
    }

    public function saveDonor(Contact $donor, ?User $actor): void
    {
        $this->entityManager->persist($donor);
        $this->entityManager->flush();
        $this->log(FinanceChanged::DONOR_SAVED, (int) $donor->getId(), $actor);
    }

    /**
     * @return list<Member>
     */
    public function memberChoices(Organization $organization): array
    {
        return $this->members->findForOrganization($organization);
    }

    /**
     * @return list<Donation>
     */
    public function all(Organization $organization): array
    {
        return $this->donations->findForOrganization($organization);
    }

    public function find(Organization $organization, int $id): ?Donation
    {
        return $this->donations->findOneOfOrganization($organization, $id);
    }

    /**
     * @return list<Donation>
     */
    public function ofMember(Member $member): array
    {
        return $member->getId() === null ? [] : $this->donations->findForMember($member);
    }

    /**
     * @return array{member: ?Member, receivedOn: DateTimeImmutable, amount: int}
     */
    public function prefillFrom(BankEntry $entry): array
    {
        $member = null;
        $iban = $this->cipher->counterpartyIbanOf($entry);
        if ($iban !== null) {
            $member = $this->mandates->payerByIban($entry->getOrganization(), $iban);
        }
        $key = $this->matcher->nameKey((string) $entry->getCounterpartyName());
        if ($member === null && $key !== '') {
            foreach ($this->members->findForOrganization($entry->getOrganization()) as $candidate) {
                if (!$candidate->isPseudonymised() && $this->matcher->nameKey($candidate->getFirstName() . ' ' . $candidate->getLastName()) === $key) {
                    $member = $candidate;
                    break;
                }
            }
        }

        return ['member' => $member, 'receivedOn' => $entry->getBookedOn(), 'amount' => $entry->getAmount()];
    }

    /**
     * @return list<TranslatableMessage>
     */
    public function violations(Donation $donation, ?BankEntry $entry): array
    {
        $violations = [];
        if (($donation->getMember() === null) === ($donation->getContact() === null)) {
            $violations[] = new TranslatableMessage('association_admin_donations.violation_one_donor');
        }
        if ($donation->getAmount() <= 0) {
            $violations[] = new TranslatableMessage('association_admin_donations.violation_amount');
        }
        $isInKind = $donation->getKind() === DonationKind::InKind;
        $hasDescription = trim((string) $donation->getDescription()) !== '' && trim((string) $donation->getValuation()) !== '';
        if ($isInKind && (!$hasDescription || $donation->getOrigin() === null)) {
            $violations[] = new TranslatableMessage('association_admin_donations.violation_in_kind');
        }
        if ($entry !== null && ($entry->getAssignment() !== null || $donation->getAmount() > $entry->getAmount() || $isInKind)) {
            $violations[] = new TranslatableMessage('association_admin_donations.violation_entry');
        }
        if ($donation->getReceivedOn() > $this->today()) {
            $violations[] = new TranslatableMessage('association_admin_donations.violation_future');
        }

        return $violations;
    }

    public function record(Donation $donation, ?BankEntry $entry, ?User $actor): void
    {
        $donation->setEntry($entry);
        $entry?->assign(EntryAssignment::Donation);
        $this->entityManager->persist($donation);
        $this->entityManager->flush();
        $this->log(FinanceChanged::DONATION_RECORDED, (int) $donation->getId(), $actor);
    }

    public function isReceipted(Donation $donation): bool
    {
        $receipt = $donation->getReceipt();

        return $receipt !== null && !$receipt->isCancelled();
    }

    public function delete(Donation $donation, ?User $actor): bool
    {
        if ($donation->getReceipt() !== null) {
            return false;
        }
        $id = (int) $donation->getId();
        $donation->getEntry()?->assign(null);
        $this->entityManager->remove($donation);
        $this->entityManager->flush();
        $this->log(FinanceChanged::DONATION_DELETED, $id, $actor);

        return true;
    }

    /**
     * @return list<Donation>
     */
    public function receiptable(Organization $organization): array
    {
        $receiptable = [];
        foreach ($this->all($organization) as $donation) {
            if (!$this->isReceipted($donation)) {
                $receiptable[] = $donation;
            }
        }

        return $receiptable;
    }

    private function log(string $change, int $id, ?User $actor): void
    {
        $this->activity->log(FinanceChanged::TYPE, $actor, ['change' => $change, 'id' => $id]);
    }
}
