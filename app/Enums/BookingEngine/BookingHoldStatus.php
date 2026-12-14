<?php

declare(strict_types=1);

namespace App\Enums\BookingEngine;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The status of a room hold. Expired can still become Paid, because a bank can confirm late.
 */
#[TypeScript]
enum BookingHoldStatus: string
{
    case Held = 'held';
    case Paid = 'paid';
    case Confirmed = 'confirmed';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Held => __('Held'),
            self::Paid => __('Paid'),
            self::Confirmed => __('Confirmed'),
            self::Expired => __('Expired'),
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, match ($this) {
            self::Held => [self::Paid, self::Expired],
            self::Expired => [self::Paid],
            self::Paid => [self::Confirmed, self::Expired],
            self::Confirmed => [],
        }, true);
    }
}
