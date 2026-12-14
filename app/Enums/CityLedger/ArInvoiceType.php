<?php

declare(strict_types=1);

namespace App\Enums\CityLedger;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ArInvoiceType: string
{
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';

    public function label(): string
    {
        return match ($this) {
            self::Invoice => __('Invoice'),
            self::CreditNote => __('Credit note'),
        };
    }
}
