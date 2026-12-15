<?php

declare(strict_types=1);

namespace App\Enums\Rates;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What happens to a package price when a guest of the party drops out. */
#[TypeScript]
enum PackageDropOutPricing: string
{
    case KeepPrice = 'keep_price';
    case Reprice = 'reprice';

    public function label(): string
    {
        return match ($this) {
            self::KeepPrice => __('Keep the price'),
            self::Reprice => __('Price again for the smaller party'),
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(static fn (self $mode): array => ['value' => $mode->value, 'label' => $mode->label()], self::cases());
    }
}
