<?php

declare(strict_types=1);

namespace App\Enums\Folio;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum RoutingRuleSource: string
{
    case BillingMode = 'billing_mode';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::BillingMode => __('Billing mode'),
            self::Manual => __('Manual'),
        };
    }
}
