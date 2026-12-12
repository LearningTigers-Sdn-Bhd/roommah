<?php

declare(strict_types=1);

namespace App\Enums\Rates;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum StayDiscountType: string
{
    case Percent = 'percent';
    case Amount = 'amount';

    public function label(): string
    {
        return match ($this) {
            self::Percent => __('Percent'),
            self::Amount => __('Fixed amount'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $type): array => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
