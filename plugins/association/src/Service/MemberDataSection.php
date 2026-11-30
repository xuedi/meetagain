<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Entity\User;
use App\Service\Member\DataSectionInterface;
use Override;
use Plugin\Association\Entity\Member;
use Plugin\Association\Repository\MemberRepository;

readonly class MemberDataSection implements DataSectionInterface
{
    public function __construct(
        private MemberRepository $members,
    ) {}

    #[Override]
    public function export(User $user): array
    {
        return [
            'association_memberships' => array_map(static fn(Member $member): array => [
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
            ], $this->members->findForUser($user)),
        ];
    }
}
