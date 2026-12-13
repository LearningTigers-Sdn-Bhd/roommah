<?php

declare(strict_types=1);

namespace App\Events\FrontDesk;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class StayCheckInUndone implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $propertyId,
        public readonly int $reservationUnitId,
    ) {}
}
