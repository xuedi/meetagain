<?php declare(strict_types=1);

namespace Plugin\Association\Service;

use App\Activity\ActivityService;
use App\Entity\User;
use App\Service\Security\ContentSanitizer;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Plugin\Association\Activity\Messages\DemandChanged;
use Plugin\Association\Emails\ReplyReceipt;
use Plugin\Association\Entity\AgendaItem;
use Plugin\Association\Entity\Assembly;
use Plugin\Association\Entity\Demand;
use Plugin\Association\Entity\DemandState;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Entity\SupportChannel;
use Plugin\Association\Entity\Supporter;
use Plugin\Association\Repository\DemandRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class DemandService
{
    public const int TEXT_MAX = 5000;
    public const int TITLE_MAX = 191;

    public function __construct(
        private DemandRepository $demands,
        private MeetingService $meetings,
        private BylawsService $bylaws,
        private AssemblyService $assemblies,
        private ContentSanitizer $sanitizer,
        private ReplyReceipt $receipt,
        private TranslatorInterface $translator,
        private ActivityService $activity,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    /**
     * @return list<Demand>
     */
    public function all(Organization $organization): array
    {
        return $this->demands->findForOrganization($organization);
    }

    /**
     * @return list<Demand>
     */
    public function open(Organization $organization): array
    {
        $today = $this->today();

        return array_values(array_filter($this->all($organization), fn(Demand $demand): bool => $this->state($demand, $today)->isOpen()));
    }

    /**
     * @return list<Demand>
     */
    public function metUnconvened(Organization $organization): array
    {
        $today = $this->today();

        return array_values(array_filter($this->all($organization), fn(Demand $demand): bool => $this->state($demand, $today) === DemandState::Met));
    }

    /**
     * @return list<Demand>
     */
    public function metInScope(?string $scopeId): array
    {
        $today = $this->today();

        return array_values(array_filter(
            $this->demands->findInScope($scopeId),
            fn(Demand $demand): bool => $this->state($demand, $today) === DemandState::Met,
        ));
    }

    public function find(Organization $organization, int $id): ?Demand
    {
        return $this->demands->findOneOfOrganization($organization, $id);
    }

    public function start(
        Organization $organization,
        Member $initiator,
        string $purpose,
        string $reasons,
        User $actor,
        string $locale,
    ): Demand|TranslatableMessage {
        return $this->create($organization, $initiator, $purpose, $reasons, $this->today(), SupportChannel::Online, $actor, $locale);
    }

    public function recordPaperDemand(
        Organization $organization,
        Member $initiator,
        string $purpose,
        string $reasons,
        DateTimeImmutable $startedOn,
        User $actor,
    ): Demand|TranslatableMessage {
        if ($startedOn->setTime(0, 0) > $this->today()) {
            return new TranslatableMessage('association_demand.refusal_date');
        }

        return $this->create($organization, $initiator, $purpose, $reasons, $startedOn, SupportChannel::Paper, $actor, null);
    }

    public function support(Demand $demand, Member $member, User $actor, string $locale): ?TranslatableMessage
    {
        $today = $this->today();
        if (!$this->state($demand, $today)->isOpen() || !$this->isCurrent($demand, $member, $today) || $demand->supporterFor($member) !== null) {
            return new TranslatableMessage('association_demand.refusal_support');
        }

        $demand->addSupporter(Supporter::of($demand, $member, SupportChannel::Online, $today, $actor));
        $this->entityManager->flush();
        $this->log($demand, DemandChanged::SUPPORTED, $actor);
        $this->sendReceipt($demand, $member, $locale);

        return null;
    }

    public function withdrawSupport(Demand $demand, Member $member, User $actor): bool
    {
        $supporter = $demand->supporterFor($member);
        $collecting = $this->state($demand, $this->today()) === DemandState::Collecting;
        if ($supporter === null || $supporter->isOnPaper() || $demand->getInitiator() === $member || !$collecting) {
            return false;
        }

        $demand->removeSupporter($supporter);
        $this->entityManager->flush();
        $this->log($demand, DemandChanged::SUPPORT_WITHDRAWN, $actor);

        return true;
    }

    /**
     * @param list<Member> $members
     */
    public function recordSignatures(Demand $demand, array $members, DateTimeImmutable $signedOn, User $actor): ?TranslatableMessage
    {
        $signedOn = $signedOn->setTime(0, 0);
        $inWindow = $signedOn >= $demand->getStartedOn() && $signedOn <= $this->today();
        if ($members === [] || !$inWindow || !$this->state($demand, $this->today())->isOpen()) {
            return new TranslatableMessage('association_demand.refusal_signatures');
        }

        foreach ($members as $member) {
            $existing = $demand->supporterFor($member);
            if ($member->getOrganization() !== $demand->getOrganization() || $existing?->isOnPaper() === true) {
                continue;
            }
            if ($existing !== null) {
                $demand->removeSupporter($existing);
                $this->entityManager->flush();
            }
            $demand->addSupporter(Supporter::of($demand, $member, SupportChannel::Paper, $signedOn, $actor));
        }
        $this->entityManager->flush();
        $this->log($demand, DemandChanged::SIGNATURES_RECORDED, $actor);

        return null;
    }

    public function refuse(Demand $demand, string $reason, User $actor): ?TranslatableMessage
    {
        $reason = $this->clean($reason, self::TEXT_MAX);
        if (!$this->state($demand, $this->today())->isOpen()) {
            return new TranslatableMessage('association_demand.refusal_closed');
        }
        if ($reason === '') {
            return new TranslatableMessage('association_demand.refusal_reason');
        }

        $demand->refuse($this->today(), $reason);
        $this->entityManager->flush();
        $this->log($demand, DemandChanged::REFUSED, $actor);

        return null;
    }

    public function withdraw(Demand $demand, Member $member, User $actor): bool
    {
        if ($demand->getInitiator() !== $member || !$this->state($demand, $this->today())->isOpen()) {
            return false;
        }

        $demand->withdraw($this->today());
        $this->entityManager->flush();
        $this->log($demand, DemandChanged::WITHDRAWN, $actor);

        return true;
    }

    public function convene(Demand $demand, User $actor, string $locale): Assembly|TranslatableMessage
    {
        $linked = $demand->getAssembly();
        if (!$this->state($demand, $this->today())->isOpen() || $linked !== null && $linked->isDraft()) {
            return new TranslatableMessage('association_demand.refusal_closed');
        }

        $assembly = $this->assemblies->draft($demand->getOrganization(), $locale);
        $assembly->setTitle(mb_substr($this->translator->trans('association_demand.assembly_title', [], null, $locale), 0, self::TITLE_MAX));
        $firstLine = explode("\n", $demand->getPurpose())[0];
        $title = mb_substr(trim($firstLine), 0, self::TITLE_MAX);
        $assembly->addAgendaItem(new AgendaItem($assembly, 1, $title, $demand->getPurpose()));
        $this->assemblies->save($assembly, $actor);
        $demand->link($assembly);
        $this->entityManager->flush();
        $this->log($demand, DemandChanged::CONVENED, $actor);

        return $assembly;
    }

    public function state(Demand $demand, DateTimeImmutable $today): DemandState
    {
        return match (true) {
            $demand->getWithdrawnOn() !== null => DemandState::Withdrawn,
            $demand->getRefusedOn() !== null => DemandState::Refused,
            $demand->isConvened() => DemandState::Convened,
            $this->counter($demand, $today)['met'] => DemandState::Met,
            default => DemandState::Collecting,
        };
    }

    /**
     * @return array{valid: int, online: int, threshold: int, base: int, met: bool, metOn: ?DateTimeImmutable}
     */
    public function counter(Demand $demand, DateTimeImmutable $today): array
    {
        $organization = $demand->getOrganization();
        $parameters = $this->bylaws->parametersInForceOn($organization, $today);
        $base = [];
        foreach ($this->meetings->electorate($organization, $today) as $member) {
            $base[(int) $member->getId()] = true;
        }

        $online = 0;
        $dates = [];
        foreach ($demand->getSupporters() as $supporter) {
            $member = $supporter->getMember();
            if ($member === null || !isset($base[(int) $member->getId()])) {
                continue;
            }
            if ($supporter->isOnPaper() || $parameters->minority->textForm) {
                $dates[] = $supporter->getSignedOn();
            } else {
                ++$online;
            }
        }
        sort($dates);
        $threshold = $this->bylaws->rulebook($organization)->minorityThreshold(count($base), $parameters);
        $met = count($dates) >= $threshold;

        return [
            'valid' => count($dates),
            'online' => $online,
            'threshold' => $threshold,
            'base' => count($base),
            'met' => $met,
            'metOn' => $met ? $dates[$threshold - 1] : null,
        ];
    }

    public function textFormAllowed(Organization $organization): bool
    {
        return $this->bylaws->parametersInForceOn($organization, $this->today())->minority->textForm;
    }

    private function create(
        Organization $organization,
        Member $initiator,
        string $purpose,
        string $reasons,
        DateTimeImmutable $startedOn,
        SupportChannel $channel,
        User $actor,
        ?string $locale,
    ): Demand|TranslatableMessage {
        $purpose = $this->clean($purpose, self::TEXT_MAX);
        $reasons = $this->clean($reasons, self::TEXT_MAX);
        if ($initiator->getOrganization() !== $organization || $initiator->isFormer($this->today())) {
            return new TranslatableMessage('association_demand.refusal_initiator');
        }
        if ($purpose === '' || $reasons === '') {
            return new TranslatableMessage('association_demand.refusal_text');
        }

        $demand = new Demand($organization, $purpose, $reasons, $initiator, $initiator->getDisplayName(), $startedOn, $this->clock->now());
        $demand->addSupporter(Supporter::of($demand, $initiator, $channel, $startedOn, $actor));
        $this->entityManager->persist($demand);
        $this->entityManager->flush();
        $this->log($demand, DemandChanged::STARTED, $actor);
        if ($locale !== null) {
            $this->sendReceipt($demand, $initiator, $locale);
        }

        return $demand;
    }

    private function isCurrent(Demand $demand, Member $member, DateTimeImmutable $today): bool
    {
        return $member->getOrganization() === $demand->getOrganization() && !$member->isFormer($today);
    }

    private function sendReceipt(Demand $demand, Member $member, string $locale): void
    {
        if (!$this->textFormAllowed($demand->getOrganization())) {
            return;
        }

        $this->receipt->send([
            'member' => $member,
            'locale' => $locale,
            'title' => $this->translator->trans('association_demand.receipt_title', [], null, $locale),
            'statement' => $this->translator->trans('association_demand.receipt_statement', ['%purpose%' => $demand->getPurpose()], null, $locale),
            'declaredAt' => $this->clock->now(),
        ]);
    }

    private function clean(string $text, int $max): string
    {
        return mb_substr(trim($this->sanitizer->toPlainText($text)), 0, $max);
    }

    private function log(Demand $demand, string $change, ?User $actor): void
    {
        $this->activity->log(DemandChanged::TYPE, $actor, [
            'demand_id' => $demand->getId(),
            'supporters' => count($demand->getSupporters()),
            'change' => $change,
        ]);
    }
}
