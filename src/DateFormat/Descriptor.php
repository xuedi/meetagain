<?php declare(strict_types=1);

namespace App\DateFormat;

use App\Form\DateStylesType;
use App\Publisher\PluginSettings\DescriptorInterface;
use Override;
use Symfony\Component\Form\FormInterface;

final readonly class Descriptor implements DescriptorInterface
{
    public const string KEY = 'date_format';

    #[Override]
    public function getKey(): string
    {
        return self::KEY;
    }

    #[Override]
    public function getPluginKey(): string
    {
        return 'core';
    }

    #[Override]
    public function isScopable(): bool
    {
        return true;
    }

    #[Override]
    public function getTitleKey(): string
    {
        return 'admin_system_config.heading_date_format';
    }

    #[Override]
    public function getIntroKey(): ?string
    {
        return null;
    }

    #[Override]
    public function getFormType(): string
    {
        return DateStylesType::class;
    }

    #[Override]
    public function getFormOptions(object $data, ?string $scopeId): array
    {
        return $data instanceof Config ? ['record' => $data] : [];
    }

    #[Override]
    public function createDefault(): object
    {
        return new Config(DateStyle::Iso, TimeStyle::H24);
    }

    #[Override]
    public function applyForm(object $data, FormInterface $form): void {}

    #[Override]
    public function getPriority(): int
    {
        return 0;
    }
}
