<?php

declare(strict_types=1);

namespace App\Enums\Owners;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum OwnerRevenueBase: string
{
    case BeforeOta = 'before_ota';
    case AfterOta = 'after_ota';

    public function label(): string
    {
        return match ($this) {
            self::BeforeOta => __('Before OTA commission'),
            self::AfterOta => __('After OTA commission'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $base): array => ['value' => $base->value, 'label' => $base->label()],
            self::cases(),
        );
    }
}
