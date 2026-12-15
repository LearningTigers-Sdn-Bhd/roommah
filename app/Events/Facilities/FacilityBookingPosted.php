<?php

declare(strict_types=1);

namespace App\Events\Facilities;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A facility booking's charge reached its folio, by hand or by the night audit.
 */
final readonly class FacilityBookingPosted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $propertyId, public int $facilityBookingId, public ?int $actorId) {}
}
