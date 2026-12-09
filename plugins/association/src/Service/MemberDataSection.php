<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Entity\User;
use App\Service\Member\DataSectionInterface;
use Override;
use Plugin\Association\Entity\Allowance;
use Plugin\Association\Entity\AllowanceDeclaration;
use Plugin\Association\Entity\Cast;
use Plugin\Association\Entity\Claim;
use Plugin\Association\Entity\Delivery;
use Plugin\Association\Entity\Demand;
use Plugin\Association\Entity\Donation;
use Plugin\Association\Entity\Elector;
use Plugin\Association\Entity\Mandate;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Motion;
use Plugin\Association\Entity\Receipt;
use Plugin\Association\Entity\RegisterExport;
use Plugin\Association\Entity\Signature;
use Plugin\Association\Entity\Supporter;
use Plugin\Association\Entity\Term;
use Plugin\Association\Repository\AllowanceRepository;
use Plugin\Association\Repository\CastRepository;
use Plugin\Association\Repository\DeliveryRepository;
use Plugin\Association\Repository\DemandRepository;
use Plugin\Association\Repository\ElectorRepository;
use Plugin\Association\Repository\MemberRepository;
use Plugin\Association\Repository\MinutesRepository;
use Plugin\Association\Repository\MotionRepository;
use Plugin\Association\Repository\RegisterExportRepository;
use Plugin\Association\Repository\TermRepository;
use Plugin\Association\Security\FinanceCipher;

readonly class MemberDataSection implements DataSectionInterface
{
    public function __construct(
        private MemberRepository $members,
        private TermRepository $terms,
        private ClaimService $claims,
        private RegisterExportRepository $exports,
        private DeliveryRepository $deliveries,
        private MotionRepository $motions,
        private ElectorRepository $voters,
        private CastRepository $casts,
        private MinutesRepository $minutes,
        private DemandRepository $demands,
        private FinanceCipher $cipher,
        private ChargeService $ledger,
        private MandateService $mandates,
        private DonationService $donations,
        private ReceiptService $receipts,
        private AllowanceRepository $allowances,
        private AllowanceService $declarations,
    ) {}

    #[Override]
    public function export(User $user): array
    {
        return [
            'association_memberships' => array_map($this->membershipRow(...), $this->members->findForUser($user)),
            'association_claims' => array_map(static fn(Claim $claim): array => [
                'association' => $claim->getOrganization()->getName(),
                'first_name' => $claim->getFirstName(),
                'last_name' => $claim->getLastName(),
                'member_number' => $claim->getMemberNumber(),
                'note' => $claim->getNote(),
                'state' => $claim->getState()->value,
                'created_at' => $claim->getCreatedAt()->format('Y-m-d H:i:s'),
                'decided_at' => $claim->getDecidedAt()?->format('Y-m-d H:i:s'),
            ], $this->claims->ofUser($user)),
            'association_export_requests' => array_map(static fn(RegisterExport $export): array => [
                'association' => $export->getOrganization()->getName(),
                'member_number' => $export->getRequester()?->getMemberNumber(),
                'exported_at' => $export->getExportedAt()->format('Y-m-d H:i:s'),
                'purpose' => $export->getPurpose()->value,
                'fields' => $export->getFields(),
                'row_count' => $export->getRowCount(),
                'reason' => $export->getReason(),
            ], $this->exports->findRequestedByUser($user)),
            'association_assembly_invitations' => array_map(static fn(Delivery $delivery): array => [
                'association' => $delivery->getAssembly()->getOrganization()->getName(),
                'assembly' => $delivery->getAssembly()->getTitle(),
                'meeting_starts_at' => $delivery->getAssembly()->getConvocation()?->getMeetingStartsAt()?->format('Y-m-d H:i:s'),
                'respond_by' => $delivery->getAssembly()->getConvocation()?->getRespondBy()?->format('Y-m-d'),
                'channel' => $delivery->getChannel()->value,
                'address' => $delivery->getAddress(),
                'delivered_on' => $delivery->getDeliveredOn()?->format('Y-m-d'),
                'note' => $delivery->getNote(),
            ], $this->deliveries->findForUser($user)),
            'association_motions' => array_map(static fn(Motion $motion): array => [
                'association' => $motion->getOrganization()->getName(),
                'number' => $motion->getNumber(),
                'assembly' => $motion->getAssembly()?->getTitle(),
                'kind' => $motion->getKind()->value,
                'channel' => $motion->getChannel()->value,
                'urgent' => $motion->isUrgent(),
                'title' => $motion->getTitle(),
                'wording' => $motion->getWording(),
                'reasoning' => $motion->getReasoning(),
                'received_at' => $motion->getReceivedAt()->format('Y-m-d H:i:s'),
                'state' => $motion->getState()->value,
                'decided_at' => $motion->getDecidedAt()?->format('Y-m-d H:i:s'),
                'refusal_reason' => $motion->getRefusalReason(),
            ], $this->motions->findForUser($user)),
            'association_meeting_attendance' => array_map(static fn(Elector $voter): array => [
                'association' => $voter->getMeeting()->getAssembly()->getOrganization()->getName(),
                'assembly' => $voter->getMeeting()->getAssembly()->getTitle(),
                'opened_at' => $voter->getMeeting()->getOpenedAt()->format('Y-m-d H:i:s'),
                'presence' => $voter->getPresence()->value,
                'checked_in_at' => $voter->getCheckedInAt()?->format('Y-m-d H:i:s'),
                'checked_out_at' => $voter->getCheckedOutAt()?->format('Y-m-d H:i:s'),
                'proxy_given_on' => $voter->getProxyReceivedOn()?->format('Y-m-d'),
            ], $this->voters->findForUser($user)),
            'association_votes' => array_map(static fn(Cast $cast): array => [
                'association' => $cast->getResolution()->getMeeting()->getAssembly()->getOrganization()->getName(),
                'assembly' => $cast->getResolution()->getMeeting()->getAssembly()->getTitle(),
                'resolution' => $cast->getResolution()->getWording(),
                'secret' => $cast->getResolution()->isSecret(),
                'choice' => $cast->getChoice()?->value,
                'candidate' => $cast->getCandidate()?->getName(),
                'weight' => $cast->getWeight(),
                'cast_at' => $cast->getCastAt()->format('Y-m-d H:i:s'),
                'received_via' => $cast->getReceivedVia()?->value,
                'received_on' => $cast->getReceivedOn()?->format('Y-m-d'),
            ], $this->casts->findForUser($user)),
            'association_minority_demands' => array_map(static fn(Demand $demand): array => [
                'association' => $demand->getOrganization()->getName(),
                'purpose' => $demand->getPurpose(),
                'reasons' => $demand->getReasons(),
                'started_on' => $demand->getStartedOn()->format('Y-m-d'),
                'refused_on' => $demand->getRefusedOn()?->format('Y-m-d'),
                'refusal_reason' => $demand->getRefusalReason(),
                'withdrawn_on' => $demand->getWithdrawnOn()?->format('Y-m-d'),
            ], $this->demands->findStartedBy($user)),
            'association_demand_support' => array_map(static fn(Supporter $supporter): array => [
                'association' => $supporter->getDemand()->getOrganization()->getName(),
                'purpose' => $supporter->getDemand()->getPurpose(),
                'channel' => $supporter->getChannel()->value,
                'signed_on' => $supporter->getSignedOn()->format('Y-m-d'),
            ], $this->demands->findSupportOf($user)),
            'association_minutes_signatures' => array_map(static fn(Signature $signature): array => [
                'association' => $signature->getMinutes()->getMeeting()->getAssembly()->getOrganization()->getName(),
                'assembly' => $signature->getMinutes()->getMeeting()->getAssembly()->getTitle(),
                'version' => $signature->getMinutes()->getVersion(),
                'role' => $signature->getRole()->value,
                'kind' => $signature->getKind()->value,
                'name' => $signature->getName(),
                'signed_on' => $signature->getSignedOn()->format('Y-m-d'),
                'checksum' => $signature->getChecksum(),
            ], $this->minutes->findSignaturesOf($user)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function membershipRow(Member $member): array
    {
        return [
            'association' => $member->getOrganization()->getName(),
            'member_number' => $member->getMemberNumber(),
            'first_name' => $member->getFirstName(),
            'last_name' => $member->getLastName(),
            'email' => $member->getEmail(),
            'phone' => $member->getPhone(),
            'street' => $member->getStreet(),
            'postal_code' => $member->getPostalCode(),
            'city' => $member->getCity(),
            'membership_type' => $member->getMembershipType()?->getName(),
            'joined_on' => $member->getJoinedOn()->format('Y-m-d'),
            'notice_received_on' => $member->getNoticeReceivedOn()?->format('Y-m-d'),
            'exit_on' => $member->getExitOn()?->format('Y-m-d'),
            'exit_reason' => $member->getExitReason()?->value,
            'paid_by' => $member->getPayer()?->getDisplayName(),
            'listing_consent_on' => $member->getListingConsentOn()?->format('Y-m-d'),
            'photo_consent_on' => $member->getPhotoConsentOn()?->format('Y-m-d'),
            'publication_consent_on' => $member->getPublicationConsentOn()?->format('Y-m-d'),
            'privacy_notice_given_on' => $member->getPrivacyNoticeGivenOn()?->format('Y-m-d'),
            'birth_date' => $this->cipher->birthDateOf($member)?->format('Y-m-d'),
            ...$this->financeRows($member),
            'offices' => array_map(static fn(Term $term): array => [
                'office' => $term->getOffice()->getName(),
                'starts_on' => $term->getStartsOn()->format('Y-m-d'),
                'planned_end_on' => $term->getPlannedEndOn()?->format('Y-m-d'),
                'ended_on' => $term->getEndedOn()?->format('Y-m-d'),
                'end_reason' => $term->getEndReason()?->value,
            ], $this->terms->findForMember($member)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function financeRows(Member $member): array
    {
        $charges = [];
        $seen = [];
        foreach ([...$this->ledger->ofMember($member), ...$this->ledger->ofPayer($member)] as $row) {
            $charge = $row['charge'];
            if (isset($seen[(int) $charge->getId()])) {
                continue;
            }
            $seen[(int) $charge->getId()] = true;
            $charges[] = [
                'reference' => $charge->getReference(),
                'description' => $charge->getDescription(),
                'for_member_number' => $charge->getMember()->getMemberNumber(),
                'amount' => $charge->getAmount(),
                'currency' => $charge->getCurrency(),
                'due_on' => $charge->getDueOn()->format('Y-m-d'),
                'open' => $row['open'],
                'state' => $row['state']->value,
            ];
        }

        return [
            'charges' => $charges,
            'mandates' => array_map(fn(Mandate $mandate): array => [
                'reference' => $mandate->getReference(),
                'account' => $this->mandates->maskedIban($mandate),
                'channel' => $mandate->getChannel()->value,
                'signed_on' => $mandate->getSignedOn()->format('Y-m-d'),
                'last_used_on' => $mandate->getLastUsedOn()?->format('Y-m-d'),
                'revoked_on' => $mandate->getRevokedOn()?->format('Y-m-d'),
                'state' => $this->mandates->stateOf($mandate)->value,
            ], $this->mandates->ofPayer($member)),
            'donations' => array_map(static fn(Donation $donation): array => [
                'received_on' => $donation->getReceivedOn()->format('Y-m-d'),
                'kind' => $donation->getKind()->value,
                'amount' => $donation->getAmount(),
                'receipt' => $donation->getReceipt()?->getNumber(),
            ], $this->donations->ofMember($member)),
            'receipts' => array_map(static fn(Receipt $receipt): array => [
                'number' => $receipt->getNumber(),
                'issued_on' => $receipt->getIssuedOn()->format('Y-m-d'),
                'total' => $receipt->getTotal(),
                'cancelled_on' => $receipt->getCancelledOn()?->format('Y-m-d'),
            ], $this->receipts->ofMember($member)),
            'allowances' => array_map(
                static fn(Allowance $allowance): array => [
                    'paid_on' => $allowance->getPaidOn()->format('Y-m-d'),
                    'kind' => $allowance->getKind(),
                    'activity' => $allowance->getActivity(),
                    'amount' => $allowance->getAmount(),
                ],
                $this->allowances->findBy(['member' => $member], ['paidOn' => 'ASC']),
            ),
            'allowance_declarations' => array_map(static fn(AllowanceDeclaration $declaration): array => [
                'kind' => $declaration->getKind(),
                'year' => $declaration->getYear(),
                'elsewhere' => $declaration->getElsewhere(),
                'signed_on' => $declaration->getSignedOn()?->format('Y-m-d'),
            ], $this->declarations->declarationsOf($member)),
        ];
    }
}
