<?php

declare(strict_types=1);

namespace App\Enums\Catalogues;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PolicyChargeMode: string
{
    case Free = 'free';
    case FixedAmount = 'fixed_amount';
    case Percentage = 'percentage';

    public function label(): string
    {
        return match ($this) {
            self::Free => __('Free'),
            self::FixedAmount => __('Fixed amount'),
            self::Percentage => __('Percentage'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $mode): array => ['value' => $mode->value, 'label' => $mode->label()],
            self::cases(),
        );
    }
}
