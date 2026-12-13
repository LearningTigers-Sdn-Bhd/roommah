<?php

declare(strict_types=1);

namespace App\Events\FrontDesk;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class StayReinstated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $propertyId,
        public readonly int $reservationId,
        public readonly int $reservationUnitId,
    ) {}
}
