<?php

declare(strict_types=1);

namespace App\Enums\Facilities;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum FacilityBookingStatus: string
{
    case Tentative = 'tentative';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Tentative => __('Tentative'),
            self::Confirmed => __('Confirmed'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Tentative => $next === self::Confirmed || $next === self::Cancelled,
            self::Confirmed => $next === self::Cancelled,
            self::Cancelled => false,
        };
    }
}
