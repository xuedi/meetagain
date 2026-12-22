<?php declare(strict_types=1);

namespace App\DateFormat;

use App\Entity\User;
use App\Publisher\PluginSettings\Resolver;
use App\Repository\UserRepository;
use App\Service\Config\LanguageTags;
use DateTimeInterface;
use LogicException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class Preference implements ResetInterface
{
    private ?Styles $current = null;

    /** @var array<string, ?Config> */
    private array $records = [];

    public function __construct(
        private readonly Resolver $resolver,
        private readonly Security $security,
        private readonly UserRepository $userRepository,
        private readonly TranslatorInterface $translator,
        private readonly LanguageTags $languageTags,
    ) {}

    public function current(): Styles
    {
        $user = $this->security->getUser();

        return $this->current ??= $this->forMember($user instanceof User ? $user : null, $this->resolver->resolveScopeId());
    }

    public function display(DateTimeInterface $date, Kind $kind): string
    {
        return $this->current()->format($date, $kind, $this->languageTags->intlLocale($this->translator->getLocale()));
    }

    public function forMember(?User $member, ?string $scopeId): Styles
    {
        $inherited = $this->forScope($scopeId);
        $dateStyle = $member?->getDateStyle() ?? $inherited->date;
        $timeStyle = $member?->getTimeStyle() ?? $inherited->time;

        return new Styles($dateStyle, $timeStyle);
    }

    public function forRecipient(string $address, ?string $scopeId): Styles
    {
        $member = $address === '' ? null : $this->userRepository->findOneBy(['email' => $address]);

        return $this->forMember($member, $scopeId);
    }

    public function currentDefault(): Styles
    {
        return $this->forScope($this->resolver->resolveScopeId());
    }

    public function forScope(?string $scopeId): Styles
    {
        $global = $this->record(null);
        $scoped = $scopeId === null ? null : $this->record($scopeId);
        $dateStyle = $scoped?->dateStyle ?? $global?->dateStyle ?? DateStyle::Iso;
        $timeStyle = $scoped?->timeStyle ?? $global?->timeStyle ?? TimeStyle::H24;

        return new Styles($dateStyle, $timeStyle);
    }

    public function record(?string $scopeId): ?Config
    {
        $memoKey = $scopeId ?? '';
        if (!array_key_exists($memoKey, $this->records)) {
            $stored = $this->resolver->resolveStore(Descriptor::KEY, $scopeId)?->load(Descriptor::KEY, $scopeId);
            $this->records[$memoKey] = $stored instanceof Config ? $stored : null;
        }

        return $this->records[$memoKey];
    }

    public function save(Config $record, ?string $scopeId): void
    {
        $store = $this->resolver->resolveStore(Descriptor::KEY, $scopeId) ?? throw new LogicException('No store persists the date format for this scope.');
        $store->save(Descriptor::KEY, $record, $scopeId);
        $this->reset();
    }

    public function reset(): void
    {
        $this->current = null;
        $this->records = [];
    }
}
