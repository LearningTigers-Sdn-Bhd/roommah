<?php

declare(strict_types=1);

namespace App\Enums\Catalogues;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum TransactionKind: string
{
    case Charge = 'charge';
    case Payment = 'payment';
    case Adjustment = 'adjustment';
    case Tax = 'tax';

    public function label(): string
    {
        return match ($this) {
            self::Charge => __('Charge'),
            self::Payment => __('Payment'),
            self::Adjustment => __('Adjustment'),
            self::Tax => __('Tax'),
        };
    }
}
