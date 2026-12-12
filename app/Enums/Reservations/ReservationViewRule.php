<?php

declare(strict_types=1);

namespace App\Enums\Reservations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ReservationViewRule: string
{
    case All = 'all';
    case Arrivals = 'arrivals';
    case Departures = 'departures';
    case InHouse = 'in_house';

    public function isMovement(): bool
    {
        return in_array($this, [self::Arrivals, self::Departures], true);
    }
}
