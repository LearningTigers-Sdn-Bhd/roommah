<?php

declare(strict_types=1);

namespace App\Enums\Folio;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ManualRowType: string
{
    case Charge = 'charge';
    case Payment = 'payment';
    case Refund = 'refund';
}
