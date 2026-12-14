<?php

declare(strict_types=1);

namespace App\Enums\Transportation;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * How a leg is charged. Included and Own add nothing to the bill.
 */
#[TypeScript]
enum TransportChargeType: string
{
    case PerPerson = 'per_person';
    case Private = 'private';
    case Included = 'included';
    case Own = 'own';

    public function label(TransportMode $mode): string
    {
        return match ($this) {
            self::PerPerson => $mode->perPersonPriceLabel(),
            self::Private => $mode->privatePriceLabel(),
            self::Included => __('In package'),
            self::Own => __('Own boat'),
        };
    }

    public function addsCharge(): bool
    {
        return $this === self::PerPerson || $this === self::Private;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(TransportMode $mode): array
    {
        return array_map(
            static fn (self $type): array => ['value' => $type->value, 'label' => $type->label($mode)],
            $mode->chargeTypes(),
        );
    }
}
