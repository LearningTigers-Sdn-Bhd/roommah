<?php

declare(strict_types=1);

namespace App\Enums\Payments;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Which Curlec keys a booking site takes payments with. Test uses Curlec's test system, so no real money moves. Each
 * payment keeps the mode it was made in, so its refund uses the same keys.
 */
#[TypeScript]
enum PaymentMode: string
{
    case Test = 'test';
    case Live = 'live';

    public function label(): string
    {
        return match ($this) {
            self::Test => __('Test payments'),
            self::Live => __('Live payments'),
        };
    }
}
