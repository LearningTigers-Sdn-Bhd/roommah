<?php

declare(strict_types=1);

namespace App\Enums\Catalogues;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum AgeBandPricing: string
{
    case Free = 'free';
    case Percent = 'percent';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::Free => __('Free'),
            self::Percent => __('Percent of adult price'),
            self::Fixed => __('Fixed amount'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $pricing): array => ['value' => $pricing->value, 'label' => $pricing->label()],
            self::cases(),
        );
    }
}
