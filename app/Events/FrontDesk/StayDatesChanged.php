<?php

declare(strict_types=1);

namespace App\Events\FrontDesk;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class StayDatesChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $propertyId,
        public readonly int $reservationId,
        public readonly int $reservationUnitId,
        public readonly string $previousArrival,
        public readonly string $previousDeparture,
        public readonly string $arrivalDate,
        public readonly string $departureDate,
    ) {}
}
